<?php

namespace App\Modules\Presence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Presence\Services\OwnStatus;
use App\Modules\Presence\Services\StudioAccess;
use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Services\MeetingRooms;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Someone pressed Masuk. The link itself opens the call in a new tab; this only puts the person's status next to it, so
 * colleagues see where they are. Whoever is not clocked in has no status to change and still gets into the call, so
 * that is no error here.
 */
class RoomController extends Controller
{
    public function __construct(
        private readonly OwnStatus $own,
        private readonly MeetingRooms $rooms,
    ) {}

    public function enter(Request $request, MeetingRoom $room): RedirectResponse
    {
        abort_unless($this->rooms->isOpen($room), 404);

        $this->own->enter($request->user(), $room);

        return back();
    }

    public function enterMeeting(Request $request, Schedule $schedule): RedirectResponse
    {
        Gate::authorize('join', $schedule);

        $room = $schedule->room;
        abort_unless($room === null ? $schedule->meeting_url !== null : $this->rooms->isOpen($room), 404);

        if (StudioAccess::allows($request->user())) {
            $this->own->enter($request->user(), $room, $schedule->ends_at === null ? null : CarbonImmutable::instance($schedule->ends_at));
        }

        return back();
    }
}
