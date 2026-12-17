<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Calculation\ShiftResult;
use App\Modules\Attendance\Calculation\ShiftRules;
use App\Modules\Attendance\Enums\EventType;
use App\Modules\Attendance\Enums\ShiftReviewFlag;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\ShiftReview;
use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Leave\Enums\LeaveKind;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveDays;
use App\Modules\Projects\Services\TimerMinutes;
use App\Modules\Shared\Audit\Auditor;
use App\Modules\Shared\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Marks on shifts that ran in a browser, for a lead to look at (D31, W9 and W10). The app cannot tell where a person
 * sits behind a browser, so it only says what it knows: no permission to work from home that date, or permission but
 * no task timer. Hours are never changed by a mark; a lead proposes a correction for that.
 */
class ShiftReviews
{
    /** How far back Tim hari ini lists marks nobody has looked at */
    public const LOOKBACK_DAYS = 31;

    public function __construct(
        private readonly LeaveDays $leaveDays,
        private readonly TimerMinutes $timer,
        private readonly TeamScope $scope,
        private readonly Settings $settings,
        private readonly Auditor $auditor,
    ) {}

    /** Brings the marks of a recalculated shift up to date. A mark that still applies keeps its review. */
    public function sync(Shift $shift, ShiftResult $result): void
    {
        if (! $this->settings->get('attendance.wfh_enabled') || ! $this->ranInBrowser($shift, $result) || $this->beforePermissions($shift)) {
            return;
        }

        $flag = $this->flagFor($shift, $result);
        $existing = ShiftReview::query()->where('shift_id', $shift->id)->get();

        $existing->reject(fn (ShiftReview $review) => $review->flag === $flag)->each->delete();

        if ($flag !== null && ! $existing->contains(fn (ShiftReview $review) => $review->flag === $flag)) {
            ShiftReview::query()->firstOrCreate(['shift_id' => $shift->id, 'flag' => $flag]);
        }
    }

    /**
     * @param  iterable<int>  $shiftIds
     * @return array<int, array{id: int, flag: string, reviewed_at: ?string, reviewed_by: ?string, note: ?string}> by shift id
     */
    public function forShifts(iterable $shiftIds): array
    {
        return ShiftReview::query()
            ->whereIn('shift_id', collect($shiftIds)->unique()->values())
            ->with('reviewer:id,name,nickname,deleted_at')
            ->get()
            ->mapWithKeys(fn (ShiftReview $review) => [$review->shift_id => self::present($review)])
            ->all();
    }

    /**
     * Marks nobody has looked at yet on shifts of the people the viewer may look at, newest first.
     *
     * @return Collection<int, ShiftReview>
     */
    public function waitingFor(User $viewer, ?CarbonImmutable $now = null): Collection
    {
        $since = Time::workDate(($now ?? CarbonImmutable::now())->subDays(self::LOOKBACK_DAYS));

        return ShiftReview::query()
            ->whereNull('reviewed_at')
            ->whereHas('shift', fn ($q) => $q
                ->where('work_date', '>=', $since)
                ->whereIn('user_id', $this->scope->people($viewer)->select('users.id')))
            ->with(['shift:id,user_id,work_date,clock_in_at,clock_out_at', 'shift.user:id,name,nickname,deleted_at'])
            ->get()
            ->sortByDesc(fn (ShiftReview $review) => $review->shift->clock_in_at)
            ->values();
    }

    /** "Sudah ditinjau" with an optional note. The first one to do it stands. */
    public function check(User $actor, ShiftReview $review, ?string $note = null): void
    {
        $shift = $review->shift;

        // The scope leaves the viewer out, so nobody ticks off their own shift
        if ($shift === null || ! $this->scope->includes($actor, $shift->user_id)) {
            throw new AuthorizationException(__('attendance::messages.review_not_yours'));
        }

        $note = trim((string) $note) !== '' ? trim((string) $note) : null;
        $changed = ShiftReview::query()
            ->whereKey($review->id)
            ->whereNull('reviewed_at')
            ->update(['reviewed_by' => $actor->id, 'reviewed_at' => Time::db(CarbonImmutable::now()), 'note' => $note]);

        if ($changed === 0) {
            throw ValidationException::withMessages(['review' => __('attendance::messages.review_done')]);
        }

        $this->auditor->record('shift_review.checked', $review, null, [
            'user_id' => $shift->user_id,
            'work_date' => $shift->work_date,
            'flag' => $review->flag->value,
            'note' => $note,
        ], $actor->id);
    }

    /** @return array{id: int, flag: string, reviewed_at: ?string, reviewed_by: ?string, note: ?string} */
    public static function present(ShiftReview $review): array
    {
        return [
            'id' => $review->id,
            'flag' => $review->flag->value,
            'reviewed_at' => Time::iso($review->reviewed_at),
            'reviewed_by' => $review->reviewer?->displayName(),
            'note' => $review->note,
        ];
    }

    private function flagFor(Shift $shift, ShiftResult $result): ?ShiftReviewFlag
    {
        if ($this->leaveDays->wfhOn($shift->user_id, $shift->work_date) === null) {
            return ShiftReviewFlag::WebWithoutWfh;
        }

        // Only a finished shift can have gone without a timer; a running one may still start it
        return $result->clockOutAt !== null && $this->timer->between($shift->user_id, $result->clockInAt, $result->clockOutAt) === 0
            ? ShiftReviewFlag::WfhNoTimer
            : null;
    }

    /** Where the shift is now, or where any part of it ran before it moved to a PC. */
    private function ranInBrowser(Shift $shift, ShiftResult $result): bool
    {
        return ShiftRules::isWebDevice($result->deviceId)
            || AttendanceEvent::query()
                ->where('shift_id', $shift->id)
                ->whereIn('type', [EventType::ClockIn, EventType::ShiftMoved, EventType::ShiftResumed])
                ->where('device_id', 'like', ShiftRules::WEB_DEVICE_PREFIX.'%')
                ->exists();
    }

    /** Nobody could ask to work from home before the type existed, so recounting an older shift never marks it. */
    private function beforePermissions(Shift $shift): bool
    {
        $since = LeaveType::query()->where('kind', LeaveKind::WorkLocation)->min('created_at');

        return $since === null || $shift->work_date < Time::workDate(CarbonImmutable::parse($since));
    }
}
