<?php

namespace App\Modules\Overtime\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Services\Bell;
use App\Modules\Overtime\Enums\Decision;
use App\Modules\Overtime\Models\OvertimeRequest;

/**
 * Tells the person in their bell about decisions on their overtime. One instance per request (scoped), so approving
 * many at once can collect what DecideOvertime reports.
 */
class OvertimeNotifier
{
    /** @var array<int, list<OvertimeRequest>>|null approvals per person, collected while a batch runs */
    private ?array $batch = null;

    public function __construct(private readonly Bell $bell) {}

    /**
     * Runs $work and then sends each person one line for everything it approved, instead of one per request. Each
     * approval in there is saved on its own, so the lines also go out when a later one fails.
     */
    public function batch(User $by, callable $work): mixed
    {
        $this->batch = [];

        try {
            return $work();
        } finally {
            $collected = $this->batch;
            $this->batch = null;

            foreach ($collected as $userId => $requests) {
                count($requests) === 1
                    ? $this->decided($requests[0], $by, Decision::Approved, changed: false)
                    : $this->bell->ring($userId, 'overtime.approved_many', ['count' => count($requests)], $by);
            }
        }
    }

    /** @param  bool  $changed  an earlier decision was replaced (3.4.7) */
    public function decided(OvertimeRequest $request, User $by, Decision $decision, bool $changed, ?string $note = null): void
    {
        if ($this->batch !== null && $decision === Decision::Approved && ! $changed) {
            $this->batch[$request->user_id][] = $request;

            return;
        }

        $kind = match (true) {
            $changed && $decision === Decision::Approved => 'overtime.changed_to_approved',
            $changed => 'overtime.changed_to_rejected',
            $decision === Decision::Approved => 'overtime.approved',
            default => 'overtime.rejected',
        };

        $this->bell->ring($request->user_id, $kind, $this->data($request), $by, $note);
    }

    /** The minutes changed after the decision, so it no longer holds (3.4.5). */
    public function reset(OvertimeRequest $request): void
    {
        $this->bell->ring($request->user_id, 'overtime.reset', $this->data($request));
    }

    /** @return array{overtime: array{id: int}, work_date: ?string} */
    private function data(OvertimeRequest $request): array
    {
        return ['overtime' => ['id' => $request->id], 'work_date' => $request->shift?->work_date];
    }
}
