<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Schedules\Models\Schedule;

/** One jadwal as the board, the project tab, and the form read it (docs/21). Load `type`, `project`, `people` first. */
class SchedulePresenter
{
    /** @return array<string, mixed> */
    public static function row(Schedule $schedule): array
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
        ];
    }
}
