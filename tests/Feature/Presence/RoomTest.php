<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Models\StatusRow;
use App\Modules\Schedules\Enums\RoomKind;
use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Services\MeetingLinks;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Attendance\Support\Desk;
use Tests\TestCase;

// docs/24: entering a room or a meeting puts the person's status next to it. Monday 2026-09-14, Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 09:00'));
    $this->rani = User::factory()->withRole(Role::Employee)->create(['nickname' => 'Rani']);
    $this->bayu = User::factory()->withRole(Role::Employee)->create(['nickname' => 'Bayu']);
    $this->room = MeetingRoom::query()->create(['name' => 'Ruang Rapat', 'kind' => RoomKind::Meeting, 'url' => 'https://discord.com/channels/1/2', 'is_active' => true]);
    $this->pantry = MeetingRoom::query()->create(['name' => 'Pantry', 'kind' => RoomKind::Social, 'url' => 'https://discord.com/channels/1/3', 'is_active' => true]);
    Desk::for($this, $this->rani)->send('clock_in', at: '09:00');
});

function enterRoom(TestCase $test, User $person, MeetingRoom $room): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($person)->from(route('studio.index'))->post(route('studio.rooms.enter', $room));
}

function enterMeeting(TestCase $test, User $person, Schedule $schedule): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($person)->from(route('my-day'))->post(route('studio.meetings.enter', $schedule));
}

function todaysMeeting(array $data = []): Schedule
{
    return Schedule::query()->create([
        'schedule_type_id' => ScheduleType::query()->where('name', 'Rapat')->value('id'),
        'title' => 'Daily',
        'starts_on' => '2026-09-14',
        'ends_on' => '2026-09-14',
        'starts_at' => Desk::time('09:00'),
        'ends_at' => Desk::time('09:20'),
        'created_by' => userWithRole(Role::ProjectManager)->id,
        ...$data,
    ]);
}

describe('rooms', function () {
    it('lists the open ones, for meetings first, with who is inside', function () {
        MeetingRoom::query()->create(['name' => 'Aula', 'kind' => RoomKind::Meeting, 'url' => 'https://discord.com/channels/1/4', 'is_active' => false]);
        enterRoom($this, $this->rani, $this->room)->assertRedirect(route('studio.index'));

        $studio = studioFor($this, $this->bayu);

        expect(collect($studio['rooms'])->pluck('name')->all())->toBe(['Ruang Rapat', 'Pantry'])
            ->and($studio['rooms'][0])->toMatchArray(['kind' => 'meeting', 'service' => 'Discord', 'url' => 'https://discord.com/channels/1/2'])
            ->and(seenBy($this, $this->bayu, $this->rani)['status'])->toBe(['key' => 'meeting', 'note' => null, 'until_at' => '2026-09-14T03:00:00.000Z', 'room' => ['id' => $this->room->id, 'name' => 'Ruang Rapat']]);
    });

    it('makes Pantry a break, and moving on leaves the last room', function () {
        enterRoom($this, $this->rani, $this->room);
        enterRoom($this, $this->rani, $this->pantry);
        expect(seenBy($this, $this->rani, $this->rani)['status'])->toMatchArray(['key' => 'break', 'room' => ['id' => $this->pantry->id, 'name' => 'Pantry']]);

        setStatus($this, $this->rani, ['status' => 'available']);
        expect(seenBy($this, $this->rani, $this->rani)['status'])->toMatchArray(['key' => 'available', 'room' => null]);
    });

    it('keeps the room when a note is added, and empties it after an hour', function () {
        enterRoom($this, $this->rani, $this->room);
        setNote($this, $this->rani, 'Bahas rig');
        expect(seenBy($this, $this->bayu, $this->rani)['status'])->toMatchArray(['note' => 'Bahas rig', 'room' => ['id' => $this->room->id, 'name' => 'Ruang Rapat']]);

        $this->travelTo(Desk::time('10:01'));
        expect(seenBy($this, $this->bayu, $this->rani)['status'])->toBe(['key' => 'available', 'note' => null, 'until_at' => null, 'room' => null]);
        setNote($this, $this->rani, 'Render');
        expect(seenBy($this, $this->bayu, $this->rani)['status']['room'])->toBeNull();
    });

    it('is no error before clocking in, and changes nothing', function () {
        enterRoom($this, $this->bayu, $this->room)->assertRedirect()->assertSessionHasNoErrors();

        expect(StatusRow::query()->count())->toBe(0);
    });

    it('is gone once closed, deleted, or on a domain that is no longer allowed', function () {
        enterRoom($this, $this->rani, $this->room);
        $this->room->update(['is_active' => false]);

        enterRoom($this, $this->rani, $this->room)->assertNotFound();
        expect(seenBy($this, $this->bayu, $this->rani)['status'])->toMatchArray(['key' => 'meeting', 'room' => null]);

        $this->room->delete();
        expect(StatusRow::query()->value('meeting_room_id'))->toBeNull();

        app(MeetingLinks::class)->setDomains(['meet.google.com'], $this->rani->id);
        enterRoom($this, $this->rani, $this->pantry)->assertNotFound();
        expect(studioFor($this, $this->bayu)['rooms'])->toBe([]);
    });

    it('stays closed to freelancers, like the page', function () {
        $freelancer = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Freelance]);

        enterRoom($this, $freelancer, $this->room)->assertForbidden();
    });
});

describe('meetings from the agenda', function () {
    it('sets Rapat until the jadwal ends, in its room', function () {
        enterMeeting($this, $this->rani, todaysMeeting(['meeting_room_id' => $this->room->id]))->assertRedirect(route('my-day'));

        expect(seenBy($this, $this->bayu, $this->rani)['status'])->toBe(['key' => 'meeting', 'note' => null, 'until_at' => '2026-09-14T02:20:00.000Z', 'room' => ['id' => $this->room->id, 'name' => 'Ruang Rapat']]);
    });

    it('falls back to an hour without an end or past it, and stops at three hours', function (?string $endsAt, string $until) {
        enterMeeting($this, $this->rani, todaysMeeting(['meeting_url' => 'https://meet.google.com/abc', 'ends_at' => $endsAt === null ? null : Desk::time($endsAt)]));

        expect(seenBy($this, $this->bayu, $this->rani)['status'])->toMatchArray(['until_at' => Desk::time($until)->utc()->format('Y-m-d\TH:i:s.v\Z'), 'room' => null]);
    })->with([[null, '10:00'], ['08:50', '10:00'], ['16:00', '12:00']]);

    it('refuses people the meeting is not for, and a jadwal without a meeting', function () {
        $review = todaysMeeting(['meeting_url' => 'https://meet.google.com/abc']);
        $review->people()->attach($this->bayu);

        enterMeeting($this, $this->rani, $review)->assertForbidden();
        enterMeeting($this, $this->rani, todaysMeeting())->assertNotFound();
        expect(StatusRow::query()->count())->toBe(0);
    });

    it('lets a freelancer in without giving them a status', function () {
        $freelancer = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Freelance]);
        Desk::for($this, $freelancer)->send('clock_in', at: '09:00');

        enterMeeting($this, $freelancer, todaysMeeting(['meeting_url' => 'https://meet.google.com/abc']))->assertRedirect();
        expect(StatusRow::query()->count())->toBe(0);
    });
});
