<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Support\Time;
use Carbon\CarbonImmutable;

/**
 * Who is clocked in right now, for pages that colleagues see (Digital Studio). Only in or out, since when, and on
 * which device: quiet PC time, a broken connection, overtime, and minutes stay on Tim hari ini, which is for leads.
 */
class WhoIsIn
{
    public function __construct(private readonly ShiftStateResolver $resolver) {}

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{in: bool, since: ?CarbonImmutable, device_id: ?string}> only people with a shift today, or one still running from yesterday
     */
    public function among(array $userIds, CarbonImmutable $now): array
    {
        $today = Time::workDate($now);

        $shifts = Shift::query()
            ->whereIn('user_id', $userIds)
            ->where(fn ($q) => $q->where('work_date', $today)->orWhereNull('clock_out_at'))
            ->get();

        $carried = $this->resolver->shifts($shifts->where('work_date', '<', $today)->whereNull('clock_out_at')->values(), $now);
        $todays = $this->resolver->workDateMany($shifts->where('work_date', $today)->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all(), $today, $now);

        $found = [];

        foreach ($carried as $resolved) {
            if ($resolved->result->isLive()) {
                $found[(int) $resolved->shift->user_id] = $this->state($resolved);
            }
        }

        foreach ($todays as $userId => $resolvedShifts) {
            foreach ($resolvedShifts as $resolved) {
                if ($resolved->result->isLive()) {
                    $found[$userId] = $this->state($resolved);
                }
            }

            if ($resolvedShifts !== []) {
                $found[$userId] ??= ['in' => false, 'since' => null, 'device_id' => null];
            }
        }

        return $found;
    }

    /** @return array{in: bool, since: ?CarbonImmutable, device_id: ?string} */
    private function state(ResolvedShift $live): array
    {
        return ['in' => true, 'since' => $live->result->clockInAt, 'device_id' => $live->result->deviceId];
    }
}
