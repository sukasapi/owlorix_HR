<?php

namespace App\Modules\Presence\Services;

use App\Modules\Attendance\Services\WhoIsIn;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Enums\PresenceStatus;
use App\Modules\Presence\Models\StatusRow;
use App\Modules\Schedules\Enums\RoomKind;
use App\Modules\Schedules\Models\MeetingRoom;
use Carbon\CarbonImmutable;

/** Changing one's own status. Only while clocked in: before and after, the status follows from the shift. */
class OwnStatus
{
    public function __construct(private readonly WhoIsIn $whoIsIn) {}

    /**
     * A new status starts without the old note, which was about the old status, and outside any room.
     *
     * @return bool false when not clocked in
     */
    public function choose(User $user, PresenceStatus $status, ?int $minutes = null): bool
    {
        $minutes ??= $status->defaultMinutes();

        return $this->start($user, $status, $minutes === null ? null : CarbonImmutable::now()->addMinutes($minutes));
    }

    /**
     * Masuk was pressed on a room or on a jadwal. Someone who enters a room for a chat is on a break, anyone else in a
     * meeting. It lasts as long as that status does by itself, or until the jadwal ends.
     *
     * @return bool false when not clocked in
     */
    public function enter(User $user, ?MeetingRoom $room, ?CarbonImmutable $endsAt = null): bool
    {
        $now = CarbonImmutable::now();
        $status = $room?->kind === RoomKind::Social ? PresenceStatus::OnBreak : PresenceStatus::Meeting;
        $until = $endsAt !== null && $endsAt > $now
            ? min($endsAt, $now->addMinutes(max(PresenceStatus::FOCUS_MINUTES)))
            : $now->addMinutes($status->defaultMinutes());

        return $this->start($user, $status, $until, $room?->id);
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

        $this->save($user, $running ? $row->status : PresenceStatus::Available, $note, $now, $running ? $row->until_at : null, $running ? $row->meeting_room_id : null);

        return true;
    }

    private function start(User $user, PresenceStatus $status, ?CarbonImmutable $until, ?int $roomId = null): bool
    {
        $now = CarbonImmutable::now();

        if ($this->clockedInSince($user, $now) === null) {
            return false;
        }

        $this->save($user, $status, null, $now, $until, $roomId);

        return true;
    }

    private function clockedInSince(User $user, CarbonImmutable $now): ?CarbonImmutable
    {
        $shift = $this->whoIsIn->among([$user->id], $now)[$user->id] ?? null;

        return $shift !== null && $shift['in'] ? $shift['since'] : null;
    }

    private function save(User $user, PresenceStatus $status, ?string $note, CarbonImmutable $now, ?CarbonImmutable $until, ?int $roomId): void
    {
        StatusRow::query()->updateOrCreate(['user_id' => $user->id], [
            'status' => $status,
            'note' => $note,
            'meeting_room_id' => $roomId,
            'set_at' => $now,
            'until_at' => $until,
        ]);

        StudioSnapshot::forget();
    }
}
