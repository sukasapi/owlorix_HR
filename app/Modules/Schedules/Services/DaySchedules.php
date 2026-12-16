<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Schedules\Models\Schedule;

/** Every jadwal on one studio date, for Digital Studio: the timed ones by their start, then the all-day ones. */
class DaySchedules
{
    public const LIMIT = 30;

    /** @return list<array<string, mixed>> rows as SchedulePresenter sends them */
    public function on(string $date): array
    {
        return Schedule::query()
            ->with(['type', 'project:id,name,code', 'people'])
            ->overlapping($date, $date)
            // A jadwal of a deleted project goes with it
            ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', Project::query()->select('id')))
            ->orderByRaw('starts_at is null or starts_on < ?', [$date])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Schedule $schedule) => SchedulePresenter::row($schedule))
            ->all();
    }
}
