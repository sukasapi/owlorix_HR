<?php

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\ShiftRecalculated;
use App\Modules\Attendance\Services\ShiftReviews;

/** Keeps the marks about where a shift was worked in step with the shift itself (D31, W9 and W10). */
class SyncShiftReviews
{
    public function __construct(private readonly ShiftReviews $reviews) {}

    public function handle(ShiftRecalculated $event): void
    {
        $this->reviews->sync($event->shift, $event->result);
    }
}
