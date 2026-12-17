<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Schedules\Models\Schedule;

/**
 * One jadwal as the board, the project tab, Digital Studio, and the form read it (docs/21). Load WITH first. Everyone
 * reads every jadwal, but the address of its meeting only goes to the people it is for (see mayJoin).
 */
class SchedulePresenter
{
    public const WITH = ['type', 'project:id,name,code', 'people', 'room'];

    /** @return array<string, mixed> */
    public static function row(Schedule $schedule, User $viewer): array
    {
        return self::cut(self::shared($schedule), $viewer->id, $viewer->hasPermission(Permission::ManageSchedules));
    }

    /**
     * The row with everything in it, for a result several people share. It goes through cut() before it reaches anyone.
     *
     * @return array<string, mixed>
     */
    public static function shared(Schedule $schedule): array
    {
        $local = fn ($at) => $at?->copy()->setTimezone(Time::zone())->format('H:i');
        $people = $schedule->people->sortBy(fn (User $u) => mb_strtolower($u->displayName()))->values();

        return [
            'kind' => 'schedule',
            'key' => 'schedule-'.$schedule->id,
            'id' => $schedule->id,
            'title' => $schedule->title,
            'type' => $schedule->type?->toOption(),
            'starts_on' => $schedule->starts_on->format('Y-m-d'),
            'ends_on' => $schedule->ends_on->format('Y-m-d'),
            'starts_at' => Time::iso($schedule->starts_at),
            'ends_at' => Time::iso($schedule->ends_at),
            // Studio wall-clock times for the form
            'start_time' => $local($schedule->starts_at),
            'end_time' => $local($schedule->ends_at),
            'project' => $schedule->project ? ['id' => $schedule->project->id, 'name' => $schedule->project->name, 'code' => $schedule->project->code] : null,
            'people' => $people->map(fn (User $u) => TaskPresenter::person($u))->all(),
            // No PIC: the entry is for everyone
            'everyone' => $people->isEmpty(),
            'note' => $schedule->note,
            'href' => $schedule->project ? route('projects.show', ['project' => $schedule->project->id, 'bagian' => 'schedules'], false) : null,
            'meeting' => self::meeting($schedule),
            'created_by' => $schedule->created_by,
        ];
    }

    /**
     * @param  array<string, mixed>  $row  from shared()
     * @param  bool  $manages  the viewer sets jadwal
     * @return array<string, mixed>
     */
    public static function cut(array $row, int $viewerId, bool $manages): array
    {
        $meeting = $row['meeting'];

        if ($meeting !== null) {
            if (! self::mayJoin($viewerId, $manages, $row['created_by'], array_column($row['people'], 'id'))) {
                $meeting['url'] = null;
            }

            // Also when its domain is no longer allowed, so the form shows what has to be replaced
            $meeting['own_url'] = $manages ? $meeting['own_url'] : null;
        }

        unset($row['created_by']);

        return [...$row, 'meeting' => $meeting];
    }

    /**
     * A client's meeting is not open to the whole studio: the address is for the PIC, whoever made the jadwal, and
     * people who set jadwal. One without PIC is for everyone.
     *
     * @param  list<int>  $peopleIds
     */
    public static function mayJoin(int $viewerId, bool $manages, int $createdBy, array $peopleIds): bool
    {
        return $manages || $peopleIds === [] || $createdBy === $viewerId || in_array($viewerId, $peopleIds, true);
    }

    /** @return array<string, mixed>|null null for a jadwal without a room or link */
    private static function meeting(Schedule $schedule): ?array
    {
        $room = $schedule->room;
        $url = $room?->url ?? $schedule->meeting_url;

        if ($url === null || $schedule->starts_at === null) {
            return null;
        }

        $links = app(MeetingLinks::class);
        $usable = ($room === null || $room->is_active) && $links->allows($url);
        [$opensAt, $closesAt] = MeetingWindow::of($schedule);

        return [
            'room' => $room ? ['id' => $room->id, 'name' => $room->name] : null,
            'service' => $links->service($url),
            'usable' => $usable,
            'url' => $usable ? $url : null,
            'own_url' => $schedule->meeting_url,
            'opens_at' => Time::iso($opensAt),
            'closes_at' => Time::iso($closesAt),
        ];
    }
}
