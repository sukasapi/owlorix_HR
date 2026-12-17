<?php

namespace App\Modules\Leave\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Services\Bell;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;

/** Tells the person in their bell what happened to their request for leave or for working from home. */
class LeaveNotifier
{
    public function __construct(private readonly Bell $bell) {}

    public function decided(LeaveRequest $request, User $by): void
    {
        $this->bell->ring(
            $request->user_id,
            $request->status === LeaveStatus::Approved ? 'leave.approved' : 'leave.rejected',
            $this->data($request),
            $by,
            $request->decision_note,
        );
    }

    /** Only reaches the person when someone else cancelled it. */
    public function cancelled(LeaveRequest $request, User $by): void
    {
        $this->bell->ring($request->user_id, 'leave.cancelled', $this->data($request), $by, $request->cancel_note);
    }

    /** Nobody decided before the first date, so the person cannot count on it (D31, W3). */
    public function expired(LeaveRequest $request): void
    {
        $this->bell->ring($request->user_id, 'leave.expired', $this->data($request));
    }

    /** @return array{leave: array{id: int, type: string, start_date: string, end_date: string}} */
    private function data(LeaveRequest $request): array
    {
        return ['leave' => [
            'id' => $request->id,
            'type' => $request->type?->name ?? '',
            'start_date' => $request->startDate(),
            'end_date' => $request->endDate(),
        ]];
    }
}
