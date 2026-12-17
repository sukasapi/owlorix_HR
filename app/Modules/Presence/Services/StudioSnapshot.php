<?php

namespace App\Modules\Presence\Services;

use App\Modules\Attendance\Services\WhoIsIn;
use App\Modules\Attendance\Support\Time;
use App\Modules\Calendar\Services\WorkdayResolver;
use App\Modules\Identity\Enums\DeviceLocation;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Leave\Services\LeaveDays;
use App\Modules\Presence\Enums\PresenceStatus;
use App\Modules\Presence\Models\StatusRow;
use App\Modules\Projects\Services\RunningTasks;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Schedules\Services\DaySchedules;
use App\Modules\Schedules\Services\MeetingRooms;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The state of the whole studio at one moment, shared by everyone who has the page open: built once every
 * CACHE_SECONDS however many people look. StudioBoard cuts it to what one viewer may see, so nothing from here goes
 * to a browser as it is.
 */
class StudioSnapshot
{
    public const CACHE_KEY = 'presence.snapshot';

    public const CACHE_SECONDS = 10;

    /** The status of someone at work who chose nothing, or whose choice has ended */
    public const AVAILABLE = ['key' => PresenceStatus::Available->value, 'note' => null, 'until_at' => null, 'room' => null];

    public function __construct(
        private readonly WhoIsIn $whoIsIn,
        private readonly LeaveDays $leaveDays,
        private readonly WorkdayResolver $workdays,
        private readonly RunningTasks $runningTasks,
        private readonly DaySchedules $schedules,
        private readonly MeetingRooms $rooms,
        private readonly HelpDesk $help,
    ) {}

    /** @return array{generated_at: string, date: string, people: list<array<string, mixed>>, rooms: list<array<string, mixed>>, agenda: list<array<string, mixed>>, help: list<array<string, mixed>>} */
    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->build(CarbonImmutable::now()));
    }

    /** After someone changes something, so they see it at once instead of after the cache runs out. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function build(CarbonImmutable $now): array
    {
        $today = Time::workDate($now);
        $rooms = $this->rooms->open();

        return [
            'generated_at' => Time::iso($now),
            'date' => $today,
            'people' => $this->people($now, $today, array_column($rooms, 'name', 'id')),
            'rooms' => $rooms,
            'agenda' => $this->schedules->on($today),
            'help' => $this->help->waiting($now),
        ];
    }

    /**
     * @param  array<int, string>  $rooms  names of the rooms that are open, by id
     * @return list<array<string, mixed>>
     */
    private function people(CarbonImmutable $now, string $today, array $rooms): array
    {
        $people = User::query()
            ->active()
            ->where('employment_type', '!=', EmploymentType::Freelance)
            ->with(['teams' => fn ($q) => $q->select('teams.id', 'teams.name')->orderBy('name')])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'nickname', 'username', 'avatar_path', 'job_title']);

        $ids = $people->modelKeys();
        $shifts = $this->whoIsIn->among($ids, $now);
        $in = array_keys(array_filter($shifts, fn (array $shift) => $shift['in']));
        $onLeave = $this->leaveDays->onDate($ids, $today);
        $atHome = $this->leaveDays->wfhDates($in, $today, $today);
        $workdays = $this->workdays->rangeMany($ids, $today, $today);
        $tasks = $this->runningTasks->of($in);
        $statuses = StatusRow::query()->whereIn('user_id', $in)->get()->keyBy('user_id');
        $inStudio = Device::query()
            ->whereIn('id', array_values(array_filter(array_column($shifts, 'device_id'))))
            ->where('location', DeviceLocation::Studio)
            ->pluck('id')
            ->flip();

        return $people->map(function (User $person) use ($shifts, $onLeave, $atHome, $today, $workdays, $tasks, $statuses, $inStudio, $rooms) {
            $shift = $shifts[$person->id] ?? null;
            $group = match (true) {
                $shift !== null => $shift['in'] ? 'in' : 'out',
                // Only that the person is away; the kind of leave stays with whoever decides it
                isset($onLeave[$person->id]) => 'away',
                ($workdays[$person->id] ?? []) !== [] => 'not_in',
                default => 'off',
            };

            return [
                ...TaskPresenter::person($person),
                'full_name' => $person->name,
                'job_title' => $person->job_title,
                'teams' => $person->teams->pluck('name')->all(),
                'team_ids' => $person->teams->modelKeys(),
                'group' => $group,
                'status' => $group === 'in' ? self::chosen($statuses->get($person->id), $shift['since'], $rooms) : null,
                // Permission to work from home says "remote" only while the person is not on a studio PC after all
                'location' => match (true) {
                    $group !== 'in' => null,
                    $shift['device_id'] !== null && $inStudio->has($shift['device_id']) => 'studio',
                    isset($atHome[$person->id][$today]) => 'remote',
                    default => null,
                },
                'task' => $tasks[$person->id] ?? null,
            ];
        })->values()->all();
    }

    /**
     * The status as chosen in this shift; one left from an earlier shift does not count.
     *
     * @param  array<int, string>  $rooms
     * @return array{key: string, note: ?string, until_at: ?string, room: array{id: int, name: string}|null}
     */
    private static function chosen(?StatusRow $row, CarbonImmutable $since, array $rooms): array
    {
        if ($row === null || $row->set_at < $since) {
            return self::AVAILABLE;
        }

        return [
            'key' => $row->status->value,
            'note' => $row->note,
            'until_at' => Time::iso($row->until_at),
            'room' => isset($rooms[$row->meeting_room_id]) ? ['id' => $row->meeting_room_id, 'name' => $rooms[$row->meeting_room_id]] : null,
        ];
    }
}
