<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Calculation\ShiftRules;
use App\Modules\Leave\Services\LeaveDays;

/**
 * Overtime is not counted from a browser on a workday someone works from home (D31, W10): it needs a registered PC.
 * The 8-hour prompt then offers only "Absen pulang", and there is no late claim for such a shift.
 *
 * Other days keep the rule of docs/02 3.11 until the new overtime rules are built, and so does a weekend or holiday
 * with permission to work from home.
 */
class WebOvertime
{
    public function __construct(private readonly LeaveDays $leaveDays) {}

    /**
     * Whether this shift, running in a browser, may not go on as overtime there.
     *
     * @param  array<string, mixed>|null  $wfhDates  the person's dates from LeaveDays::wfhDates, when already read
     */
    public function refused(ResolvedShift $resolved, ?array $wfhDates = null): bool
    {
        return ShiftRules::isWebDevice($resolved->result->deviceId) && $this->refusedFor($resolved, $wfhDates);
    }

    /**
     * The same for a shift about to move to a browser.
     *
     * @param  array<string, mixed>|null  $wfhDates
     */
    public function refusedFor(ResolvedShift $resolved, ?array $wfhDates = null): bool
    {
        $date = $resolved->shift->work_date;

        return $resolved->isWorkday
            && ($wfhDates !== null ? isset($wfhDates[$date]) : $this->leaveDays->wfhOn($resolved->shift->user_id, $date) !== null);
    }

    /**
     * The shifts of one person a late claim can still be filed for.
     *
     * @param  list<ResolvedShift>  $shifts
     * @return list<ResolvedShift>
     */
    public function claimable(array $shifts): array
    {
        return array_values(array_filter(
            $shifts,
            fn (ResolvedShift $r) => $r->result->claimableUntil !== null && ! $this->refused($r),
        ));
    }
}
