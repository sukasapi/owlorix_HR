<?php

namespace App\Modules\Leave\Services;

use App\Modules\Calendar\Services\WorkdayResolver;
use App\Modules\Identity\Models\User;
use App\Modules\Leave\Enums\LeaveKind;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which dates a leave request covers. Only workdays for the person count (Calendar\Services\WorkdayResolver), so
 * weekends and holidays never use up leave, and a date the studio opened for them does (docs/14 4.2).
 *
 * `approvedDates` is the contract other modules read (Team today, reports, workload): approved leave only. Days with
 * permission to work from home are days at work (D31, W1), so they are never among them; `wfhDates` reads those.
 */
class LeaveDays
{
    public function __construct(private readonly WorkdayResolver $resolver) {}

    /** @return list<string> Y-m-d workdays of the person between both dates, inclusive */
    public function workdays(User $user, string $from, string $until): array
    {
        if ($from > $until) {
            return [];
        }

        $days = [];

        foreach ($this->resolver->range($user, $from, $until) as $date => $verdict) {
            if ($verdict->isWorkday) {
                $days[] = $date;
            }
        }

        return $days;
    }

    /**
     * Workdays with approved leave, per person, cut to [from, until].
     *
     * @param  list<int>  $userIds
     * @return array<int, list<string>> every requested id is a key; the dates are sorted Y-m-d strings
     */
    public function approvedDates(array $userIds, string $from, string $until): array
    {
        return array_map(
            fn (array $dates) => array_keys($dates),
            $this->approvedByDate($userIds, $from, $until),
        );
    }

    /**
     * Approved leave on one date, for people whose workday it is, with the type to show (Team today).
     *
     * @param  list<int>  $userIds
     * @return array<int, array{request_id: int, type: string}> only people on leave that date
     */
    public function onDate(array $userIds, string $date): array
    {
        $found = [];

        foreach ($this->approvedByDate($userIds, $date, $date) as $userId => $dates) {
            if (isset($dates[$date])) {
                $found[$userId] = $dates[$date];
            }
        }

        return $found;
    }

    /**
     * Dates with approved permission to work from home, per person, cut to [from, until]. Unlike leave it covers
     * weekends and holidays too; `is_workday` tells them apart (see countWfh).
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, array{approved_by: ?string, is_workday: bool}>> every requested id is a key; dates sorted
     */
    public function wfhDates(array $userIds, string $from, string $until): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $result = array_fill_keys($ids, []);

        if ($ids === [] || $from > $until) {
            return $result;
        }

        $requests = $this->approved($ids, $from, $until, LeaveKind::WorkLocation)->with('decider:id,name,nickname')->get();

        if ($requests->isEmpty()) {
            return $result;
        }

        $workdays = $this->resolver->rangeMany($requests->pluck('user_id')->unique()->values()->all(), $from, $until);

        foreach ($requests as $request) {
            $isWorkday = array_flip($workdays[$request->user_id] ?? []);

            foreach (CarbonPeriod::create(max($from, $request->startDate()), min($until, $request->endDate())) as $day) {
                $date = $day->toDateString();
                $result[$request->user_id][$date] = [
                    'approved_by' => $request->decider?->displayName(),
                    'is_workday' => isset($isWorkday[$date]),
                ];
            }
        }

        return $result;
    }

    /** @return array{approved_by: ?string, is_workday: bool}|null null without permission for that date */
    public function wfhOn(int $userId, string $date): ?array
    {
        return $this->wfhDates([$userId], $date, $date)[$userId][$date] ?? null;
    }

    /**
     * Days worked from home as the month pages count them: workdays with permission, and a weekend or holiday inside
     * a longer permission only when the person clocked in on it.
     *
     * @param  array<string, array{approved_by: ?string, is_workday: bool}>  $dates  one person's dates from wfhDates
     * @param  list<string>  $shiftDates  work dates with a shift
     */
    public static function countWfh(array $dates, array $shiftDates): int
    {
        $worked = array_flip($shiftDates);

        return count(array_filter(
            $dates,
            fn (array $day, string $date) => $day['is_workday'] || isset($worked[$date]),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * @param  list<int>  $ids
     * @return Builder<LeaveRequest>
     */
    private function approved(array $ids, string $from, string $until, LeaveKind $kind): Builder
    {
        return LeaveRequest::query()
            ->where('status', LeaveStatus::Approved)
            ->whereIn('user_id', $ids)
            ->overlapping($from, $until)
            ->whereHas('type', fn (Builder $q) => $q->where('kind', $kind))
            ->orderBy('start_date')
            ->orderBy('id');
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, array{request_id: int, type: string}>> keyed by user id, then by sorted date
     */
    private function approvedByDate(array $userIds, string $from, string $until): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $result = array_fill_keys($ids, []);

        if ($ids === [] || $from > $until) {
            return $result;
        }

        $requests = $this->approved($ids, $from, $until, LeaveKind::Absence)->with('type:id,name')->get();

        if ($requests->isEmpty()) {
            return $result;
        }

        // One calendar read for everyone over the span their requests touch
        $start = max($from, $requests->min(fn (LeaveRequest $r) => $r->startDate()));
        $end = min($until, $requests->max(fn (LeaveRequest $r) => $r->endDate()));
        $byUser = $requests->groupBy('user_id');
        $workdays = $this->resolver->rangeMany($byUser->keys()->all(), $start, $end);

        foreach ($byUser as $userId => $own) {
            foreach ($workdays[$userId] ?? [] as $date) {
                $request = $own->first(fn (LeaveRequest $r) => $date >= $r->startDate() && $date <= $r->endDate());

                if ($request !== null) {
                    $result[$userId][$date] = ['request_id' => $request->id, 'type' => $request->type?->name ?? ''];
                }
            }
        }

        return $result;
    }
}
