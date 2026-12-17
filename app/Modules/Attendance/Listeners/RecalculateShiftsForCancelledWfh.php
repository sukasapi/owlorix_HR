<?php

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Services\ShiftRecalculator;
use App\Modules\Leave\Events\WfhCancelled;

/** D31, W3: shifts already worked on those dates lose the permission they ran under, so their marks are set again. */
class RecalculateShiftsForCancelledWfh
{
    public function __construct(private readonly ShiftRecalculator $recalculator) {}

    public function handle(WfhCancelled $event): void
    {
        $this->recalculator->recalculateShifts(Shift::query()
            ->where('user_id', $event->userId)
            ->whereBetween('work_date', [$event->from, $event->until])
            ->pluck('id'));
    }
}
