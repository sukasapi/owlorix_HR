<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Schedules\Enums\RoomKind;
use App\Modules\Schedules\Models\MeetingRoom;

/** The rooms people can enter now, for Digital Studio and the jadwal form. */
class MeetingRooms
{
    public function __construct(private readonly MeetingLinks $links) {}

    public function isOpen(MeetingRoom $room): bool
    {
        return $room->is_active && $this->links->allows($room->url);
    }

    /** @return list<array{id: int, name: string, kind: string, service: string, url: string}> rooms for meetings first */
    public function open(): array
    {
        return MeetingRoom::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (MeetingRoom $room) => $this->isOpen($room))
            ->sortBy(fn (MeetingRoom $room) => $room->kind === RoomKind::Meeting ? 0 : 1)
            ->map(fn (MeetingRoom $room) => [
                'id' => $room->id,
                'name' => $room->name,
                'kind' => $room->kind->value,
                'service' => (string) $this->links->service($room->url),
                'url' => $room->url,
            ])
            ->values()
            ->all();
    }
}
