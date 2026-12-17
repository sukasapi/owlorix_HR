<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Schedules\Models\Schedule;
use Carbon\CarbonImmutable;

/** When a jadwal with a room or link shows its Masuk button. */
class MeetingWindow
{
    public const OPENS_BEFORE_MINUTES = 10;

    /** Meetings run over, and someone whose connection dropped has to get back in */
    public const CLOSES_AFTER_MINUTES = 30;

    public const WITHOUT_END_MINUTES = 120;

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} for a jadwal with a start time */
    public static function of(Schedule $schedule): array
    {
        $start = CarbonImmutable::instance($schedule->starts_at);
        $lastDay = $schedule->ends_on->format('Y-m-d');

        return [$start->subMinutes(self::OPENS_BEFORE_MINUTES), match (true) {
            $schedule->ends_at !== null => CarbonImmutable::instance($schedule->ends_at)->addMinutes(self::CLOSES_AFTER_MINUTES),
            $lastDay > $schedule->starts_on->format('Y-m-d') => CarbonImmutable::parse($lastDay, Time::zone())->endOfDay()->utc(),
            default => $start->addMinutes(self::WITHOUT_END_MINUTES),
        }];
    }
}
