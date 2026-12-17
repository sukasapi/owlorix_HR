<?php

use App\Modules\Attendance\Enums\ShiftStatus;
use App\Modules\Attendance\Models\ShiftReview;
use App\Modules\Attendance\Services\WeekTarget;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\DeviceLocation;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organization\Models\Team;
use App\Modules\Presence\Services\StudioSnapshot;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskWorkSession;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Settings\Settings;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Attendance\Support\Desk;
use Tests\Feature\Leave\Support\LeaveFixtures;
use Tests\Feature\WebClock\Support\Browser;
use Tests\TestCase;

// Working from home through the browser (D31, W8 to W12). Monday 2026-09-14, Saturday 2026-09-19, Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 08:00'));
    LeaveFixtures::type('wfh')->forceFill(['created_at' => '2026-09-01 00:00:00'])->save();
    app(Settings::class)->set('attendance.regular_limit_minutes', 60);

    $this->person = userWithRole(Role::Employee);
    $this->lead = userWithRole(Role::TeamLead);
    $this->admin = userWithRole(Role::Superadmin);
    Team::factory()->create(['name' => 'Animation', 'lead_user_id' => $this->lead->id])->members()->attach([$this->person->id, $this->lead->id]);
    $this->browser = new Browser($this, $this->person);
});

function atHome(User $person, string $from = '2026-09-14', ?string $until = null): void
{
    LeaveFixtures::wfh($person, $from, $until ?? $from, LeaveStatus::Approved, ['decided_by' => test()->lead->id]);
}

/** @return list<string> */
function marks(User $person): array
{
    return ShiftReview::query()->whereHas('shift', fn ($q) => $q->where('user_id', $person->id))->get()->map(fn ($r) => $r->flag->value)->all();
}

function runTimer(User $person, string $from, ?string $until): void
{
    $project = Project::query()->create(['name' => 'Iklan', 'status' => ProjectStatus::Active]);
    $sub = $project->subProjects()->create(['name' => 'Episode 1', 'status' => ProjectStatus::Active]);
    $task = Task::query()->create(['project_id' => $project->id, 'sub_project_id' => $sub->id, 'priority' => 'normal', 'title' => 'Animasi', 'status' => TaskStatus::InProgress, 'created_by' => $person->id]);
    TaskWorkSession::query()->create([
        'task_id' => $task->id,
        'user_id' => $person->id,
        'started_at' => Desk::time($from),
        'ended_at' => $until === null ? null : Desk::time($until),
    ]);
}

function visit(TestCase $test, User $viewer, string $route, array $query = []): TestResponse
{
    app('auth')->forgetGuards();
    StudioSnapshot::forget();

    return $test->actingAs($viewer)->get(route($route, $query))->assertOk();
}

describe('T37: marks for a lead to look at', function () {
    it('marks a web shift on a date without permission, as soon as it starts', function () {
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00')->assertSessionHasNoErrors();

        expect(marks($this->person))->toBe(['web_without_wfh']);

        $this->browser->keepAlive('09:20');
        $this->browser->post('/absen/pulang', at: '09:21');

        expect(marks($this->person))->toBe(['web_without_wfh']);
    });

    it('marks a web shift on a WFH day without a timer, once it has ended', function () {
        atHome($this->person);
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');

        expect(marks($this->person))->toBe([]);

        $this->browser->post('/absen/pulang', at: '09:03');

        expect(marks($this->person))->toBe(['wfh_no_timer']);
    });

    it('leaves a WFH shift with a timer alone, also while the timer still runs', function (string $from, ?string $until, array $expected) {
        atHome($this->person);
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        runTimer($this->person, $from, $until);
        $this->browser->post('/absen/pulang', at: '09:03');

        expect(marks($this->person))->toBe($expected);
    })->with([
        'during the shift' => ['09:01', '09:02:30', []],
        'still running' => ['09:01', null, []],
        'before the shift only' => ['08:10', '08:50', ['wfh_no_timer']],
    ]);

    it('never marks a shift on a PC, with or without permission', function () {
        Desk::for($this, $this->person)->send('clock_in', at: '2026-09-14 09:00');
        expect(marks($this->person))->toBe([]);

        $colleague = userWithRole(Role::Employee);
        atHome($colleague);
        Desk::for($this, $colleague, 'PC-ANIM-08')->send('clock_in', at: '09:05');
        expect(marks($colleague))->toBe([]);
    });

    it('marks a shift that began in a browser and moved to a PC', function () {
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        Desk::for($this, $this->person)->send('shift_moved', at: '09:03');

        expect($this->browser->shift()->refresh()->id)->not->toBeNull()
            ->and(marks($this->person))->toBe(['web_without_wfh']);
    });

    it('marks nothing while the studio has switched WFH off, nor on dates before the type existed', function (string $case) {
        $case === 'off'
            ? app(Settings::class)->set('attendance.wfh_enabled', false)
            : LeaveFixtures::type('wfh')->forceFill(['created_at' => '2026-09-15 03:00:00'])->save();

        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');

        expect(marks($this->person))->toBe([]);
    })->with(['off', 'before']);

    it('marks the shift again when Superadmin cancels the permission afterwards', function () {
        atHome($this->person);
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        $this->browser->post('/absen/pulang', at: '09:03');
        $review = ShiftReview::query()->sole();
        $this->actingAs($this->lead)->post(route('team.location-review', $review))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->post(route('leave.cancel', LeaveRequest::query()->sole()), ['note' => 'Salah tanggal'])
            ->assertSessionHasNoErrors();

        expect(ShiftReview::query()->sole())
            ->flag->value->toBe('web_without_wfh')
            ->reviewed_at->toBeNull();
    });
});

describe('looking at a mark', function () {
    beforeEach(function () {
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        $this->review = ShiftReview::query()->sole();
        app('auth')->forgetGuards();
    });

    it('lets the lead tick it off with a note, once, and keeps it through a recalculation', function () {
        $this->actingAs($this->lead)->from(route('team.today'))
            ->post(route('team.location-review', $this->review), ['note' => 'PC studio sedang diservis'])
            ->assertRedirect(route('team.today'))->assertSessionHasNoErrors();

        $this->actingAs($this->lead)->post(route('team.location-review', $this->review), ['note' => 'lagi'])->assertSessionHasErrors('review');
        $this->browser->post('/absen/pulang', at: '09:03');

        expect($this->review->refresh())
            ->reviewed_by->toBe($this->lead->id)
            ->note->toBe('PC studio sedang diservis')
            ->and(AuditLog::query()->where('action', 'shift_review.checked')->sole())
            ->actor_id->toBe($this->lead->id)
            ->after->toMatchArray(['user_id' => $this->person->id, 'work_date' => '2026-09-14', 'flag' => 'web_without_wfh']);

        $row = collect(visit($this, $this->admin, 'admin.audit.index')->inertiaProps('entries.data'))->firstWhere('action', 'shift_review.checked');

        expect($row['subject'])->toMatchArray(['kind' => 'shift', 'person' => $this->person->name, 'date' => '2026-09-14']);
    });

    it('refuses everyone outside the rule', function (Closure $who) {
        $this->actingAs($who($this))->post(route('team.location-review', $this->review))->assertForbidden();

        expect($this->review->refresh()->reviewed_at)->toBeNull();
    })->with([
        'the person' => [fn ($t) => $t->person],
        'Superadmin' => [fn ($t) => $t->admin],
        'a lead of another team' => [function () {
            $other = userWithRole(Role::TeamLead);
            Team::factory()->create(['lead_user_id' => $other->id]);

            return $other;
        }],
    ]);

    it('keeps a lead from ticking off their own shift', function () {
        (new Browser($this, $this->lead))->post('/absen/masuk', at: '2026-09-14 09:05');
        $own = ShiftReview::query()->whereHas('shift', fn ($q) => $q->where('user_id', $this->lead->id))->sole();

        app('auth')->forgetGuards();
        $this->actingAs($this->lead)->post(route('team.location-review', $own))->assertForbidden();

        $manager = userWithRole(Role::ProjectManager);
        $this->actingAs($manager)->post(route('team.location-review', $own))->assertSessionHasNoErrors();
        expect($own->refresh()->reviewed_by)->toBe($manager->id);
    });

    it('shows on Tim hari ini: the label on the row, and the list of what still waits', function () {
        atHome($this->person, '2026-09-15');

        visit($this, $this->lead, 'team.today')->assertInertia(fn ($page) => $page
            ->has('location_reviews', 1)
            ->where('location_reviews.0.id', $this->review->id)
            ->where('location_reviews.0.flag', 'web_without_wfh')
            ->where('board.people.0.location_mark', ['flag' => 'web_without_wfh', 'reviewed' => false])
            ->where('board.people.0.wfh', false));

        visit($this, $this->admin, 'team.today')->assertInertia(fn ($page) => $page->where('location_reviews', null));

        $this->actingAs($this->lead)->post(route('team.location-review', $this->review));
        $this->travelTo(Desk::time('2026-09-15 08:00'));

        visit($this, $this->lead, 'team.today')->assertInertia(fn ($page) => $page
            ->has('location_reviews', 0)
            ->where('board.people.0.wfh', true)
            ->where('board.people.0.group', 'not_started')
            ->where('board.people.0.leave', null));
    });
});

describe('overtime from a browser on a WFH day (L9, W10)', function () {
    it('offers only clocking out at the 8-hour mark, and refuses "Lanjut lembur"', function () {
        atHome($this->person);
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        $this->browser->keepAlive('10:01');

        expect($this->browser->summary()['open_shift'])->toMatchArray(['status' => 'prompted', 'overtime_refused' => true]);

        $this->browser->post('/absen/lembur', ['reason' => 'Menyelesaikan shot terakhir'])->assertSessionHasErrors(['clock' => 'overtime_not_from_web']);
        $this->browser->post('/absen/pulang', at: '10:02')->assertSessionHasNoErrors();

        expect($this->browser->shift())
            ->status->toBe(ShiftStatus::Closed)
            ->regular_minutes->toBe(60)
            ->overtime_minutes->toBe(0);
    });

    it('gives no late claim for such a shift', function () {
        atHome($this->person);
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        $this->browser->keepAlive('10:50');
        $shift = $this->browser->shift();
        $summary = $this->browser->summary('11:00');

        expect($summary['status'])->toBe('signed_out')
            ->and($summary['late_claims'])->toBe([]);

        $this->browser->post('/absen/klaim', [
            'shift_id' => $shift->id, 'reason' => 'Masih render, prompt tidak terlihat', 'work_report' => 'Render shot 7', 'ended_at' => '2026-09-14 10:40',
        ])->assertSessionHasErrors(['ended_at' => 'overtime_not_from_web']);

        visit($this, $this->person, 'history', ['bulan' => '2026-09'])
            ->assertInertia(fn ($page) => $page->where('days.13.shifts.0.late_claim', null));
        visit($this, $this->person, 'overtime.mine')->assertInertia(fn ($page) => $page->where('late_claims', []));
    });

    it('does not let overtime on a PC move to a browser', function () {
        atHome($this->person);
        $desk = Desk::for($this, $this->person);
        $desk->send('clock_in', at: '2026-09-14 09:00');
        $desk->send('overtime_start', ['reason' => 'Render harus selesai malam ini'], '10:00');

        $this->browser->post('/absen/pindah', at: '10:01')->assertSessionHasErrors(['clock' => 'overtime_not_from_web']);
    });

    it('keeps the web overtime rule on other days', function () {
        $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
        $this->browser->keepAlive('10:01');

        expect($this->browser->summary()['open_shift']['overtime_refused'])->toBeFalse();
        $this->browser->post('/absen/lembur', ['reason' => 'Menyelesaikan shot terakhir'])->assertSessionHasNoErrors();
    });

    it('keeps the weekend rule with permission for that Saturday: a reason, then approval', function () {
        atHome($this->person, '2026-09-19');

        $this->browser->post('/absen/masuk', ['reason' => 'Render ulang adegan 4'], '2026-09-19 09:00')->assertSessionHasNoErrors();

        expect($this->browser->summary('09:02'))
            ->status->toBe('overtime')
            ->open_shift->overtime_refused->toBeFalse();
    });
});

describe('Hari ini and Digital Studio', function () {
    it('says who approved today, and asks for the timer while none runs', function () {
        expect($this->browser->summary('2026-09-14 08:30')['wfh'])->toBeNull();

        atHome($this->person);
        expect($this->browser->summary()['wfh'])->toBe(['approved_by' => $this->lead->displayName(), 'timer_missing' => false]);

        $this->browser->post('/absen/masuk', at: '09:00');
        expect($this->browser->summary()['wfh']['timer_missing'])->toBeTrue();

        runTimer($this->person, '09:00', null);
        expect($this->browser->summary()['wfh']['timer_missing'])->toBeFalse();
    });

    it('shows "remote" only for someone in, with permission, and not on a studio PC', function () {
        $place = fn (User $person) => collect(visit($this, $this->lead, 'studio.index')->viewData('page')['props']['studio']['people'])->firstWhere('id', $person->id)['location'];

        atHome($this->person);
        expect($place($this->person))->toBeNull();

        $this->browser->post('/absen/masuk', at: '09:00');
        expect($place($this->person))->toBe('remote');

        $desk = Desk::for($this, $this->person)->at('09:03');
        Device::query()->whereKey($desk->device->id)->update(['location' => DeviceLocation::Studio]);
        $desk->send('shift_moved');
        expect($place($this->person))->toBe('studio');
    });
});

it('counts WFH days in Riwayat up to today, and a Saturday only when worked', function () {
    atHome($this->person, '2026-09-14', '2026-09-19');
    $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
    $this->browser->post('/absen/pulang', at: '09:03');
    $this->travelTo(Desk::time('2026-09-16 09:00'));

    visit($this, $this->person, 'history', ['bulan' => '2026-09'])->assertInertia(fn ($page) => $page
        ->where('totals.wfh_days', 3)
        ->where('days.12.wfh', null)
        ->where('days.13.wfh.approved_by', $this->lead->displayName())
        ->where('days.18.wfh.approved_by', $this->lead->displayName())
        ->where('days.13.shifts.0.review.flag', 'wfh_no_timer')
        ->where('days.13.shifts.0.review.reviewed_at', null));

    $this->travelTo(Desk::time('2026-09-21 09:00'));

    visit($this, $this->person, 'history', ['bulan' => '2026-09'])
        ->assertInertia(fn ($page) => $page->where('totals.wfh_days', 5));
});

it('counts WFH days in Laporan and names the mark in the last Excel columns', function () {
    atHome($this->person, '2026-09-14', '2026-09-16');
    $this->browser->post('/absen/masuk', at: '2026-09-14 09:00');
    $this->browser->post('/absen/pulang', at: '09:03');
    $this->browser->post('/absen/masuk', at: '2026-09-17 09:00');
    $this->browser->post('/absen/pulang', at: '09:03');
    $person = fn () => collect(visit($this, $this->admin, 'reports.index', ['bulan' => '2026-09'])->viewData('page')['props']['report']['groups'])
        ->flatMap(fn ($group) => $group['people'])->firstWhere('id', $this->person->id);

    $this->travelTo(Desk::time('2026-09-15 20:00'));
    expect($person()['wfh_days'])->toBe(2);

    $this->travelTo(Desk::time('2026-10-05 10:00'));
    expect($person())->toMatchArray(['wfh_days' => 3, 'leave_days' => 0, 'days_worked' => 2]);

    $path = visit($this, $this->admin, 'reports.export', ['bulan' => '2026-09'])->baseResponse->getFile()->getPathname();

    try {
        $book = IOFactory::load($path);
        $summary = $book->getSheetByName('Ringkasan')->rangeToArray('A1:U20', null, false, false, false);
        $daily = $book->getSheetByName('Harian')->rangeToArray('A1:R3', null, false, false, false);
    } finally {
        @unlink($path);
    }

    expect($summary[0][20])->toBe('Hari WFH')
        ->and(collect($summary)->first(fn ($row) => $row[2] === $this->person->username)[20])->toBe(3)
        ->and(array_slice($daily[1], 16))->toBe(['Ya', 'WFH lewat web, timer tugas tidak jalan (belum ditinjau)'])
        ->and(array_slice($daily[2], 16))->toBe([null, 'Absen web, tanpa izin WFH (belum ditinjau)']);
});

it('T34: does not lower the weekly target', function () {
    $week = fn () => app(WeekTarget::class)->forUser($this->person, WeekTarget::mondayOf('2026-09-14'));
    $before = $week()['target_minutes'];
    atHome($this->person, '2026-09-14', '2026-09-18');

    expect($before)->toBeGreaterThan(0)->and($week()['target_minutes'])->toBe($before);
});
