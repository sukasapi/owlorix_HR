<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Schedules\Enums\RoomKind;
use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Services\MeetingLinks;
use App\Modules\Shared\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Attendance\Support\Desk;
use Tests\TestCase;

// docs/24: rooms, the domains their links may be on, and the room or link of a jadwal. Monday 2026-09-14, Asia/Jakarta.

const DISCORD_ROOM = 'https://discord.com/channels/111/222';
const MEET_LINK = 'https://meet.google.com/abc-defg-hij';

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 08:00'));
    $this->admin = userWithRole(Role::Superadmin);
    $this->pm = userWithRole(Role::ProjectManager);
    $this->rani = userWithRole(Role::Employee);
    $this->bayu = userWithRole(Role::Employee);
    $this->meeting = ScheduleType::query()->where('name', 'Rapat')->firstOrFail();
});

function meetingRoom(array $data = []): MeetingRoom
{
    return MeetingRoom::query()->create(['name' => 'Ruang Rapat', 'kind' => RoomKind::Meeting, 'url' => DISCORD_ROOM, ...$data])->refresh();
}

function saveRoom(TestCase $test, array $data, ?MeetingRoom $room = null): TestResponse
{
    $data = ['name' => 'Ruang Rapat', 'kind' => 'meeting', 'url' => DISCORD_ROOM, ...$data];

    return $room === null
        ? $test->actingAs($test->admin)->post(route('admin.meeting-rooms.store'), $data)
        : $test->actingAs($test->admin)->put(route('admin.meeting-rooms.update', $room), $data);
}

function saveMeeting(TestCase $test, array $data, ?Schedule $schedule = null): TestResponse
{
    $data = ['schedule_type_id' => $test->meeting->id, 'title' => 'Review klien', 'starts_on' => '2026-09-14', 'start_time' => '10:00', 'end_time' => '11:00', ...$data];

    return $schedule === null
        ? $test->actingAs($test->pm)->post(route('schedules.store'), $data)
        : $test->actingAs($test->pm)->put(route('schedules.update', $schedule), $data);
}

/** The `meeting` part of the first jadwal on this person's board. */
function meetingSeenBy(TestCase $test, User $viewer): ?array
{
    app('auth')->forgetGuards();

    return collect($test->actingAs($viewer)->getJson(route('agenda.week', ['cakupan' => 'all']))->assertOk()->json('days'))
        ->flatMap(fn (array $day) => $day['items'])
        ->firstWhere('kind', 'schedule')['meeting'];
}

describe('where a link may lead', function () {
    it('takes https on an allowed domain or below it', function (string $url, string $service) {
        expect(app(MeetingLinks::class)->allows($url))->toBeTrue()
            ->and(app(MeetingLinks::class)->service($url))->toBe($service);
    })->with([
        [DISCORD_ROOM, 'Discord'],
        ['https://discord.gg/abc', 'Discord'],
        ['https://canary.discord.com/channels/1/2', 'Discord'],
        ['https://Meet.Google.com/abc-defg-hij?authuser=0', 'Google Meet'],
        ['https://discord.com', 'Discord'],
    ]);

    it('refuses everything else', function (string $url) {
        expect(app(MeetingLinks::class)->allows($url))->toBeFalse();
        saveRoom($this, ['url' => $url])->assertSessionHasErrors('url');
        saveMeeting($this, ['meeting_url' => $url])->assertSessionHasErrors('meeting_url');
    })->with([
        'http' => ['http://discord.com/channels/1/2'],
        'another site' => ['https://evil.example/discord.com'],
        'the domain as a prefix' => ['https://discord.com.evil.example/x'],
        'the domain as an ending' => ['https://notdiscord.com/x'],
        'a parent of an allowed domain' => ['https://sites.google.com/x'],
        'a user name' => ['https://discord.com@evil.example/x'],
        'a backslash' => ['https://discord.com\@evil.example/x'],
        'a port' => ['https://discord.com:8443/x'],
        'a script' => ['javascript:alert(1)//https://discord.com/'],
        'a line break' => ["https://discord.com/x\nhttps://evil.example"],
        'a space' => ['https://discord.com/x y'],
        'no scheme' => ['discord.com/channels/1/2'],
    ]);

    it('lets only Superadmin change the domains, and understands pasted addresses', function () {
        foreach ([$this->pm, $this->rani] as $other) {
            $this->actingAs($other)->put(route('admin.meeting-rooms.domains'), ['domains' => 'zoom.us'])->assertForbidden();
        }

        $this->actingAs($this->admin)->put(route('admin.meeting-rooms.domains'), ['domains' => "Meet.Google.com\nhttps://zoom.us/j/123, zoom.us"])->assertSessionHasNoErrors();

        expect(app(MeetingLinks::class)->domains())->toBe(['meet.google.com', 'zoom.us'])
            ->and(AuditLog::query()->where('action', 'meeting_room.domains_changed')->firstOrFail()->after)->toBe(['domains' => ['meet.google.com', 'zoom.us']]);

        foreach (['', '  ', 'bukan domain', 'localhost', '10.0.0.1', implode(' ', array_map(fn (int $i) => "a{$i}.com", range(1, 21)))] as $refused) {
            $this->actingAs($this->admin)->put(route('admin.meeting-rooms.domains'), ['domains' => $refused])->assertSessionHasErrors('domains');
        }

        expect(app(MeetingLinks::class)->domains())->toBe(['meet.google.com', 'zoom.us']);
    });

    it('does not send the domains to the desktop app', function () {
        expect(array_keys(config('owlorix.settings')))->not->toContain('meetings.domains');
    });
});

describe('rooms in Pengaturan', function () {
    it('is for Superadmin only', function (Role $role) {
        $room = meetingRoom();
        $this->actingAs(userWithRole($role));

        $this->get(route('admin.meeting-rooms.index'))->assertForbidden();
        $this->post(route('admin.meeting-rooms.store'), ['name' => 'Pantry', 'kind' => 'social', 'url' => DISCORD_ROOM])->assertForbidden();
        $this->put(route('admin.meeting-rooms.update', $room), ['name' => 'Lain', 'kind' => 'meeting', 'url' => DISCORD_ROOM])->assertForbidden();
        $this->delete(route('admin.meeting-rooms.destroy', $room))->assertForbidden();
        expect(MeetingRoom::query()->pluck('name')->all())->toBe(['Ruang Rapat']);
    })->with([Role::Employee, Role::TeamLead, Role::ProjectManager, Role::ProjectDirector]);

    it('adds, renames, closes, and deletes a room, each with an audit entry', function () {
        saveRoom($this, ['name' => '  Ruang   Rapat '])->assertSessionHasNoErrors();
        $room = MeetingRoom::query()->firstOrFail();
        saveRoom($this, [])->assertSessionHasErrors('name');
        saveRoom($this, ['name' => 'Ruang Besar'], $room)->assertSessionHasNoErrors();
        saveRoom($this, ['name' => 'Ruang Besar', 'is_active' => false], $room)->assertSessionHasNoErrors();

        expect($room->refresh()->only('name', 'is_active'))->toBe(['name' => 'Ruang Besar', 'is_active' => false]);

        $this->delete(route('admin.meeting-rooms.destroy', $room))->assertSessionHasNoErrors();
        expect(MeetingRoom::query()->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'like', 'meeting_room.%')->orderBy('id')->pluck('action')->all())
            ->toBe(['meeting_room.created', 'meeting_room.updated', 'meeting_room.updated', 'meeting_room.deleted']);
    });

    it('keeps a room that a jadwal uses', function () {
        $room = meetingRoom();
        saveMeeting($this, ['meeting_room_id' => $room->id])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->delete(route('admin.meeting-rooms.destroy', $room))->assertSessionHasErrors('room');
        $this->actingAs($this->admin)->get(route('admin.meeting-rooms.index'))->assertInertia(fn ($page) => $page
            ->component('admin/meeting-rooms/Index')
            ->where('rooms.0.schedules_count', 1)
            ->where('rooms.0.upcoming_count', 1)
            ->where('rooms.0.service', 'Discord')
            ->where('domains', ['discord.com', 'discord.gg', 'meet.google.com']));
    });

    it('still renames and closes a room whose domain was taken off the list', function () {
        $room = meetingRoom();
        app(MeetingLinks::class)->setDomains(['meet.google.com'], $this->admin->id);

        saveRoom($this, ['name' => 'Ruang Lama', 'is_active' => false], $room)->assertSessionHasNoErrors();
        saveRoom($this, ['url' => 'https://discord.com/channels/9/9'], $room)->assertSessionHasErrors('url');
        $this->get(route('admin.meeting-rooms.index'))->assertInertia(fn ($page) => $page->where('rooms.0.url_allowed', false)->where('rooms.0.service', null));
    });
});

describe('the room or link of a jadwal', function () {
    it('keeps one of the two, and neither without a time', function () {
        $room = meetingRoom();

        saveMeeting($this, ['meeting_room_id' => $room->id, 'meeting_url' => MEET_LINK])->assertSessionHasNoErrors();
        $schedule = Schedule::query()->firstOrFail();
        expect($schedule->only('meeting_room_id', 'meeting_url'))->toBe(['meeting_room_id' => $room->id, 'meeting_url' => null]);

        saveMeeting($this, ['meeting_room_id' => '', 'meeting_url' => '  '.MEET_LINK.' '], $schedule)->assertSessionHasNoErrors();
        expect($schedule->refresh()->only('meeting_room_id', 'meeting_url'))->toBe(['meeting_room_id' => null, 'meeting_url' => MEET_LINK]);

        $after = AuditLog::query()->where('action', 'schedule.updated')->firstOrFail();
        expect($after->before['meeting_room'])->toBe('Ruang Rapat')->and($after->after['meeting_url'])->toBe(MEET_LINK);

        $period = ScheduleType::query()->where('name', 'Periode produksi')->value('id');
        saveMeeting($this, ['schedule_type_id' => $period, 'meeting_url' => MEET_LINK], $schedule)->assertSessionHasNoErrors();
        expect($schedule->refresh()->meeting_url)->toBeNull();
    });

    it('offers open rooms only, but an entry keeps its closed one', function () {
        $room = meetingRoom();
        saveMeeting($this, ['meeting_room_id' => $room->id])->assertSessionHasNoErrors();
        $schedule = Schedule::query()->firstOrFail();
        $room->update(['is_active' => false]);

        $this->actingAs($this->pm)->getJson(route('schedules.options'))->assertJsonPath('rooms', []);
        saveMeeting($this, ['meeting_room_id' => $room->id])->assertSessionHasErrors('meeting_room_id');
        saveMeeting($this, ['meeting_room_id' => $room->id, 'title' => 'Ganti judul'], $schedule)->assertSessionHasNoErrors();
        expect(meetingSeenBy($this, $this->pm))->toMatchArray(['usable' => false, 'url' => null, 'room' => ['id' => $room->id, 'name' => 'Ruang Rapat']]);
    });

    it('gives the address to the PIC, the maker, and people who set jadwal, and only the rest of the row to others', function () {
        saveMeeting($this, ['meeting_url' => MEET_LINK, 'people' => [$this->rani->id]])->assertSessionHasNoErrors();

        foreach ([$this->rani, $this->pm, $this->admin] as $invited) {
            expect(meetingSeenBy($this, $invited)['url'])->toBe(MEET_LINK);
        }

        expect(meetingSeenBy($this, $this->bayu))->toMatchArray(['url' => null, 'own_url' => null, 'usable' => true, 'service' => 'Google Meet'])
            ->and(meetingSeenBy($this, $this->rani)['own_url'])->toBeNull();

        Schedule::query()->firstOrFail()->update(['created_by' => $this->bayu->id]);
        expect(meetingSeenBy($this, $this->bayu)['url'])->toBe(MEET_LINK);
    });

    it('does not leak the address anywhere in the answers for people outside the meeting', function () {
        $project = Project::query()->create(['name' => 'Film Pendek', 'status' => ProjectStatus::Active]);
        saveMeeting($this, ['meeting_url' => MEET_LINK, 'people' => [$this->rani->id], 'project_id' => $project->id])->assertSessionHasNoErrors();
        app('auth')->forgetGuards();

        foreach ([route('agenda.week', ['cakupan' => 'all']), route('schedules.project', $project), route('studio.index')] as $address) {
            $answer = $this->actingAs($this->bayu)->get($address)->assertOk()->getContent();
            expect($answer)->toContain('Review klien')->not->toContain('abc-defg-hij');
        }
    });

    it('gives a jadwal without PIC to everyone', function () {
        saveMeeting($this, ['meeting_url' => MEET_LINK])->assertSessionHasNoErrors();

        expect(meetingSeenBy($this, $this->bayu)['url'])->toBe(MEET_LINK);
    });

    it('switches the button off when the domain leaves the list, and still lets the entry be changed', function () {
        saveMeeting($this, ['meeting_url' => MEET_LINK])->assertSessionHasNoErrors();
        $schedule = Schedule::query()->firstOrFail();
        app(MeetingLinks::class)->setDomains(['discord.com'], $this->admin->id);

        expect(meetingSeenBy($this, $this->bayu))->toMatchArray(['usable' => false, 'url' => null, 'own_url' => null])
            ->and(meetingSeenBy($this, $this->pm))->toMatchArray(['usable' => false, 'url' => null, 'own_url' => MEET_LINK]);

        saveMeeting($this, ['title' => 'Judul baru', 'meeting_url' => MEET_LINK], $schedule)->assertSessionHasNoErrors();
        saveMeeting($this, ['meeting_url' => 'https://meet.google.com/lain'], $schedule)->assertSessionHasErrors('meeting_url');
    });

    it('opens ten minutes before and closes after', function (array $data, string $opens, string $closes) {
        saveMeeting($this, ['meeting_url' => MEET_LINK, ...$data])->assertSessionHasNoErrors();
        $meeting = meetingSeenBy($this, $this->pm);
        $at = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone('Asia/Jakarta')->format('m-d H:i');

        expect([$at($meeting['opens_at']), $at($meeting['closes_at'])])->toBe([$opens, $closes]);
    })->with([
        'half an hour after the end' => [[], '09-14 09:50', '09-14 11:30'],
        'two hours in without an end' => [['end_time' => ''], '09-14 09:50', '09-14 12:00'],
        'the end of the last day of a period' => [fn () => ['schedule_type_id' => ScheduleType::query()->where('name', 'Render')->value('id'), 'end_time' => '', 'ends_on' => '2026-09-16'], '09-14 09:50', '09-16 23:59'],
    ]);

    it('includes a freelancer who is PIC', function () {
        $freelancer = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Freelance]);
        saveMeeting($this, ['meeting_url' => MEET_LINK, 'people' => [$freelancer->id]])->assertSessionHasNoErrors();

        expect(meetingSeenBy($this, $freelancer)['url'])->toBe(MEET_LINK);
    });
});
