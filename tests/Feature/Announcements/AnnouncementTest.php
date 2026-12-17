<?php

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Models\AnnouncementRead;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Auth\ImposterSession;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Attendance\Support\Desk;
use Tests\TestCase;

// Pengumuman (docs/23). Monday 2026-09-14, Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 10:00'));
    $this->manager = User::factory()->withRole(Role::ProjectManager)->create(['name' => 'Sekar Manajer', 'nickname' => 'Sekar']);
    $this->rani = User::factory()->withRole(Role::Employee)->create(['name' => 'Rani Wulandari', 'nickname' => 'Rani']);
    $this->bayu = User::factory()->withRole(Role::Employee)->create(['name' => 'Bayu Pratama', 'nickname' => 'Bayu']);
});

/** @param  array<string, mixed>  $data */
function announce(TestCase $test, User $author, array $data = []): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($author)->from(route('announcements.index'))->post(route('announcements.store'), [
        'title' => 'Studio tutup Jumat',
        'body' => "Listrik gedung diperbaiki.\nKerja dari rumah kalau sudah berizin.",
        'important' => false,
        'expires_on' => '2026-09-18',
        ...$data,
    ]);
}

/** @param  array<string, mixed>  $data */
function changeAnnouncement(TestCase $test, User $editor, Announcement $announcement, array $data = []): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($editor)->from(route('announcements.index'))->put(route('announcements.update', $announcement), [
        'title' => $announcement->title,
        'body' => $announcement->body,
        'important' => $announcement->important,
        'expires_on' => $announcement->expires_on?->toDateString(),
        ...$data,
    ]);
}

function markAnnouncementRead(TestCase $test, User $person, Announcement $announcement, ?int $revision = null): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($person)->from(route('announcements.index'))->post(route('announcements.read', $announcement), ['revision' => $revision ?? $announcement->revision]);
}

/** @return array<string, mixed> page props */
function announcementsFor(TestCase $test, User $viewer, string $route = 'announcements.index'): array
{
    app('auth')->forgetGuards();

    return $test->actingAs($viewer)->get(route($route))->assertOk()->viewData('page')['props'];
}

function bellOf(User $person): array
{
    return $person->notifications()->where('type', 'announcement.important')->get()->map(fn ($n) => [$n->data['announcement']['title'], $n->read_at !== null])->all();
}

describe('access', function () {
    it('is a tab for everyone in the studio, and only Project Manager and up write', function (Role $role, bool $writes) {
        $user = userWithRole($role);
        $props = announcementsFor($this, $user);

        expect(navChildren($props['nav'], 'studio')->all())->toContain('studio', 'announcements')
            ->and($props['can_manage'])->toBe($writes);

        announce($this, $user)->assertStatus($writes ? 302 : 403);
        expect(Announcement::query()->count())->toBe($writes ? 1 : 0);
    })->with([
        [Role::Employee, false],
        [Role::TeamLead, false],
        [Role::ProjectManager, true],
        [Role::ProjectDirector, true],
        [Role::Superadmin, true],
    ]);

    it('refuses changes and deletes from people who only read', function () {
        announce($this, $this->manager);
        $announcement = Announcement::query()->sole();

        changeAnnouncement($this, $this->rani, $announcement, ['title' => 'Lain'])->assertForbidden();
        $this->actingAs($this->rani)->delete(route('announcements.destroy', $announcement))->assertForbidden();

        expect($announcement->refresh()->title)->toBe('Studio tutup Jumat');
    });

    it('keeps freelancers out, like Digital Studio', function () {
        $freelancer = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Freelance]);
        announce($this, $this->manager, ['important' => true]);

        app('auth')->forgetGuards();
        $this->actingAs($freelancer)->get(route('announcements.index'))->assertForbidden();
        markAnnouncementRead($this, $freelancer, Announcement::query()->sole())->assertForbidden();

        expect(bellOf($freelancer))->toBe([])
            ->and(collect(announcementsFor($this, $this->manager)['current'][0]['readers']['unread'])->pluck('id'))->not->toContain($freelancer->id);
    });

    it('sends guests to sign in', function () {
        $this->get(route('announcements.index'))->assertRedirect(route('sign-in'));
    });
});

describe('writing', function () {
    it('shows the newest first with its author, and keeps line breaks', function () {
        announce($this, $this->manager, ['body' => "Baris satu.\r\nBaris dua.  "])->assertSessionHasNoErrors();
        $this->travelTo(Desk::time('11:00'));
        announce($this, $this->manager, ['title' => 'Jadwal dailies berubah', 'expires_on' => null]);

        $current = announcementsFor($this, $this->rani)['current'];

        expect(array_column($current, 'title'))->toBe(['Jadwal dailies berubah', 'Studio tutup Jumat'])
            ->and($current[1]['body'])->toBe("Baris satu.\nBaris dua.")
            ->and($current[1]['by'])->toBe('Sekar')
            ->and($current[1]['expires_on'])->toBe('2026-09-18')
            ->and($current[0]['expires_on'])->toBeNull();
    });

    it('checks the form', function (array $data, string $field) {
        announce($this, $this->manager, $data)->assertSessionHasErrors($field);
        expect(Announcement::query()->count())->toBe(0);
    })->with([
        'no title' => [['title' => '  '], 'title'],
        'title too long' => [['title' => str_repeat('a', 121)], 'title'],
        'no text' => [['body' => " \n "], 'body'],
        'text too long' => [['body' => str_repeat('a', 2001)], 'body'],
        'last day already over' => [['expires_on' => '2026-09-13'], 'expires_on'],
        'not a date' => [['expires_on' => 'besok'], 'expires_on'],
    ]);

    it('accepts today as the last day, and the longest text with line breaks', function () {
        announce($this, $this->manager, ['expires_on' => '2026-09-14', 'body' => str_repeat("baris\r\n", 333).'ab'])->assertSessionHasNoErrors();
        expect(mb_strlen(Announcement::query()->sole()->body))->toBe(2000);
    });

    it('moves one to the past list after its last day, by the studio date', function () {
        announce($this, $this->manager, ['expires_on' => '2026-09-18']);

        $this->travelTo(Desk::time('2026-09-18 23:59'));
        expect(announcementsFor($this, $this->rani)['current'])->toHaveCount(1);

        $this->travelTo(Desk::time('2026-09-19 00:00'));
        $props = announcementsFor($this, $this->rani);
        expect($props['current'])->toBe([])
            ->and(collect($props['past']['data'])->pluck('title')->all())->toBe(['Studio tutup Jumat']);
    });

    it('records writing, changing, and deleting in Log audit', function () {
        announce($this, $this->manager);
        $announcement = Announcement::query()->sole();
        changeAnnouncement($this, $this->manager, $announcement, ['title' => 'Studio tutup Kamis']);
        changeAnnouncement($this, $this->manager, $announcement->refresh());
        $this->actingAs($this->manager)->delete(route('announcements.destroy', $announcement))->assertRedirect();

        $log = AuditLog::query()->where('action', 'like', 'announcement.%')->orderBy('id')->get();
        expect($log->pluck('action')->all())->toBe(['announcement.created', 'announcement.updated', 'announcement.deleted'])
            ->and($log[1]->before['title'])->toBe('Studio tutup Jumat')
            ->and($log[1]->after['title'])->toBe('Studio tutup Kamis')
            ->and(Announcement::query()->count())->toBe(0);

        $row = collect(announcementsFor($this, userWithRole(Role::Superadmin), 'admin.audit.index')['entries']['data'])->firstWhere('action', 'announcement.deleted');
        expect($row['subject'])->toMatchArray(['kind' => 'announcement', 'label' => 'Studio tutup Kamis']);
    });

    it('says when the text was changed, and not when only its last day was', function () {
        announce($this, $this->manager);
        $announcement = Announcement::query()->sole();

        changeAnnouncement($this, $this->manager, $announcement, ['expires_on' => '2026-09-20']);
        expect($announcement->refresh()->edited_at)->toBeNull();

        changeAnnouncement($this, $this->manager, $announcement, ['body' => 'Isi baru.']);
        expect($announcement->refresh()->edited_at)->not->toBeNull();
    });

    it('lets the text of one that is over be corrected without a new date', function () {
        announce($this, $this->manager);
        $this->travelTo(Desk::time('2026-10-01 10:00'));
        $announcement = Announcement::query()->sole();

        changeAnnouncement($this, $this->manager, $announcement, ['title' => 'Studio tutup 18 September'])->assertSessionHasNoErrors();
        changeAnnouncement($this, $this->manager, $announcement->refresh(), ['expires_on' => '2026-09-20'])->assertSessionHasErrors('expires_on');
    });
});

describe('important ones', function () {
    beforeEach(function () {
        announce($this, $this->manager, ['important' => true])->assertSessionHasNoErrors();
        $this->announcement = Announcement::query()->sole();
    });

    it('rings everyone once except the author, and waits in the menu until the person marks it', function () {
        $gone = User::factory()->withRole(Role::Employee)->create(['status' => UserStatus::Suspended]);

        expect(bellOf($this->rani))->toBe([['Studio tutup Jumat', false]])
            ->and(bellOf($this->manager))->toBe([])
            ->and(bellOf($gone))->toBe([]);

        $props = announcementsFor($this, $this->rani);
        expect($props['nav_badges']->announcements)->toBe(1)
            ->and($props['current'][0]['waiting'])->toBeTrue()
            ->and($props['current'][0])->not->toHaveKey('readers');
        expect((array) announcementsFor($this, $this->manager)['nav_badges'])->not->toHaveKey('announcements');

        markAnnouncementRead($this, $this->rani, $this->announcement)->assertSessionHasNoErrors();

        $props = announcementsFor($this, $this->rani);
        expect((array) $props['nav_badges'])->not->toHaveKey('announcements')
            ->and($props['current'][0]['waiting'])->toBeFalse()
            ->and($props['current'][0]['read_at'])->not->toBeNull()
            ->and(bellOf($this->rani))->toBe([['Studio tutup Jumat', true]])
            ->and(bellOf($this->bayu))->toBe([['Studio tutup Jumat', false]]);
    });

    it('shows the writers who has read it and who has not', function () {
        $this->travelTo(Desk::time('10:30'));
        markAnnouncementRead($this, $this->rani, $this->announcement);

        $readers = announcementsFor($this, $this->manager)['current'][0]['readers'];

        expect(array_column($readers['read'], 'id'))->toBe([$this->rani->id])
            ->and($readers['read'][0]['read_at'])->toBe('2026-09-14T03:30:00.000Z')
            ->and(array_column($readers['unread'], 'id'))->toBe([$this->bayu->id]);
    });

    it('keeps the first time when the button is pressed twice', function () {
        markAnnouncementRead($this, $this->rani, $this->announcement);
        $this->travelTo(Desk::time('12:00'));
        markAnnouncementRead($this, $this->rani, $this->announcement)->assertSessionHasNoErrors();

        expect(AnnouncementRead::query()->sole()->read_at->toIso8601ZuluString())->toBe('2026-09-14T03:00:00Z');
    });

    it('keeps the marks after a small correction, and asks again when the writer says so', function () {
        markAnnouncementRead($this, $this->rani, $this->announcement);

        changeAnnouncement($this, $this->manager, $this->announcement, ['title' => 'Studio tutup hari Jumat']);
        expect(announcementsFor($this, $this->rani)['current'][0]['waiting'])->toBeFalse();

        changeAnnouncement($this, $this->manager, $this->announcement->refresh(), ['title' => 'Studio tutup Kamis', 'ask_again' => true]);
        $props = announcementsFor($this, $this->rani);

        expect($props['current'][0]['waiting'])->toBeTrue()
            ->and($props['current'][0]['read_at'])->toBeNull()
            // The old line is replaced, so the bell holds one per announcement
            ->and(bellOf($this->rani))->toBe([['Studio tutup Kamis', false]])
            ->and(announcementsFor($this, $this->manager)['current'][0]['readers']['read'])->toBe([]);
    });

    it('refuses a mark for a text that changed after the page was loaded', function () {
        changeAnnouncement($this, $this->manager, $this->announcement, ['title' => 'Studio tutup Kamis', 'ask_again' => true]);

        markAnnouncementRead($this, $this->rani, $this->announcement, 1)->assertSessionHasErrors(['revision' => __('announcements::messages.changed_meanwhile')]);
        expect(AnnouncementRead::query()->count())->toBe(0);

        markAnnouncementRead($this, $this->rani, $this->announcement, 2)->assertSessionHasNoErrors();
        expect(AnnouncementRead::query()->count())->toBe(1);
    });

    it('never records a mark from someone signed in as the person', function () {
        config(['owlorix.imposter.enabled' => true]);
        $superadmin = userWithRole(Role::Superadmin);

        $this->actingAs($this->rani)->withSession([ImposterSession::KEY => $superadmin->id])
            ->post(route('announcements.read', $this->announcement), ['revision' => 1])
            ->assertSessionHasErrors('revision');

        expect(AnnouncementRead::query()->count())->toBe(0)
            ->and(bellOf($this->rani))->toBe([['Studio tutup Jumat', false]]);
    });

    it('stops asking once it is over', function () {
        $this->travelTo(Desk::time('2026-09-19 08:00'));

        expect((array) announcementsFor($this, $this->rani)['nav_badges'])->not->toHaveKey('announcements');
        markAnnouncementRead($this, $this->rani, $this->announcement)->assertSessionHasNoErrors();
        expect(AnnouncementRead::query()->count())->toBe(0);
    });

    it('does not count people who joined after it was over', function () {
        $this->travelTo(Desk::time('2026-09-25 08:00'));
        $late = userWithRole(Role::Employee);

        $readers = announcementsFor($this, $this->manager)['past']['data'][0]['readers'];
        expect(array_column($readers['unread'], 'id'))->toContain($this->rani->id)->not->toContain($late->id);
    });

    it('waits for someone who joins while it is current', function () {
        $new = userWithRole(Role::Employee);

        expect(announcementsFor($this, $new)['nav_badges']->announcements)->toBe(1);
    });

    it('leaves every bell when it is deleted', function () {
        $this->actingAs($this->manager)->delete(route('announcements.destroy', $this->announcement));

        expect(bellOf($this->rani))->toBe([]);
    });

    it('rings when an ordinary one becomes important', function () {
        announce($this, $this->manager, ['title' => 'Makan siang bersama']);
        $ordinary = Announcement::query()->where('title', 'Makan siang bersama')->sole();
        expect(bellOf($this->rani))->toHaveCount(1);

        changeAnnouncement($this, $this->manager, $ordinary, ['important' => true]);
        expect(bellOf($this->rani))->toHaveCount(2);
    });

    it('opens Pengumuman from the bell', function () {
        $id = $this->rani->notifications()->sole()->id;

        $this->actingAs($this->rani)->post(route('inbox.open', $id))->assertRedirect(route('announcements.index'));
    });
});

describe('on Digital Studio', function () {
    it('shows the oldest waiting one in full and the newest three titles', function () {
        announce($this, $this->manager, ['title' => 'Penting A', 'important' => true]);
        $this->travelTo(Desk::time('10:05'));
        announce($this, $this->manager, ['title' => 'Penting B', 'important' => true]);

        foreach (['Satu', 'Dua', 'Tiga', 'Empat'] as $i => $title) {
            $this->travelTo(Desk::time('10:'.(10 + $i)));
            announce($this, $this->manager, ['title' => $title]);
        }

        $seen = announcementsFor($this, $this->rani, 'studio.index')['announcements'];

        expect($seen['waiting']['title'])->toBe('Penting A')
            ->and($seen['waiting']['body'])->toContain('Listrik gedung')
            ->and($seen['waiting_count'])->toBe(2)
            ->and(array_column($seen['latest'], 'title'))->toBe(['Empat', 'Tiga', 'Dua']);

        markAnnouncementRead($this, $this->rani, Announcement::query()->where('title', 'Penting A')->sole());
        expect(announcementsFor($this, $this->rani, 'studio.index')['announcements']['waiting']['title'])->toBe('Penting B');
    });

    it('is empty without announcements', function () {
        expect(announcementsFor($this, $this->rani, 'studio.index')['announcements'])->toBe(['waiting' => null, 'waiting_count' => 0, 'latest' => []]);
    });
});
