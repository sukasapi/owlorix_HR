<?php

namespace App\Modules\Presence\Services;

use App\Modules\Attendance\Services\WhoIsIn;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Enums\PresenceStatus;
use App\Modules\Presence\Models\StatusRow;
use Carbon\CarbonImmutable;

/** Changing one's own status. Only while clocked in: before and after, the status follows from the shift. */
class OwnStatus
{
    public function __construct(private readonly WhoIsIn $whoIsIn) {}

    /**
     * A new status starts without the old note, which was about the old status.
     *
     * @return bool false when not clocked in
     */
    public function choose(User $user, PresenceStatus $status, ?int $minutes = null): bool
    {
        $now = CarbonImmutable::now();

        if ($this->clockedInSince($user, $now) === null) {
            return false;
        }

        $minutes ??= $status->defaultMinutes();
        $this->save($user, $status, null, $now, $minutes === null ? null : $now->addMinutes($minutes));

        return true;
    }

    /** @return bool false when not clocked in */
    public function note(User $user, ?string $note): bool
    {
        $now = CarbonImmutable::now();
        $since = $this->clockedInSince($user, $now);

        if ($since === null) {
            return false;
        }

        $row = StatusRow::query()->where('user_id', $user->id)->first();
        $running = $row !== null && $row->set_at >= $since && ($row->until_at === null || $row->until_at > $now);

        $this->save($user, $running ? $row->status : PresenceStatus::Available, $note, $now, $running ? $row->until_at : null);

        return true;
    }

    private function clockedInSince(User $user, CarbonImmutable $now): ?CarbonImmutable
    {
        $shift = $this->whoIsIn->among([$user->id], $now)[$user->id] ?? null;

        return $shift !== null && $shift['in'] ? $shift['since'] : null;
    }

    private function save(User $user, PresenceStatus $status, ?string $note, CarbonImmutable $now, ?CarbonImmutable $until): void
    {
        StatusRow::query()->updateOrCreate(['user_id' => $user->id], [
            'status' => $status,
            'note' => $note,
            'set_at' => $now,
            'until_at' => $until,
        ]);

        StudioSnapshot::forget();
    }
}
