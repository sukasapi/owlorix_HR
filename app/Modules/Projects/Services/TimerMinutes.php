<?php

namespace App\Modules\Projects\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Projects\Models\TaskWorkSession;
use Carbon\CarbonImmutable;

/** How long a person's task timer ran between two moments, whichever tasks it ran on. */
class TimerMinutes
{
    public function between(int $userId, CarbonImmutable $from, CarbonImmutable $until): int
    {
        $seconds = TaskWorkSession::query()
            ->where('user_id', $userId)
            ->where('started_at', '<', Time::db($until))
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', Time::db($from)))
            ->get(['started_at', 'ended_at'])
            ->sum(function (TaskWorkSession $session) use ($from, $until) {
                $start = $from->max($session->started_at);
                $end = $session->ended_at === null ? $until : $until->min($session->ended_at);

                return max(0, $start->diffInSeconds($end, false));
            });

        return intdiv((int) $seconds, 60);
    }
}
