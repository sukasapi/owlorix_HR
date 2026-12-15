<?php

namespace App\Modules\Projects\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Notifications\TaskNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells people about changes to tasks they are part of (docs/19 section 2). Runs inside the caller's transaction, so
 * a change that rolls back leaves no notification. Nobody is told about their own action, and only active people are
 * told. One instance per request (scoped), so a batch started by a controller collects what TaskParts::sync adds.
 */
class TaskNotifier
{
    public const NOTE_LENGTH = 160;

    /** @var list<array{user_id: int, task: Task, by: User}>|null assignments collected while a batch runs */
    private ?array $batch = null;

    /**
     * Runs $work and then sends one notification per person for every task it assigned them, instead of one per
     * task: making 52 shots with an animator on each stage would otherwise send them 52 notifications.
     */
    public function batch(callable $work): mixed
    {
        if ($this->batch !== null) {
            return $work();
        }

        $this->batch = [];

        try {
            $result = $work();
            $collected = $this->batch;
        } finally {
            $this->batch = null;
        }

        foreach (collect($collected)->groupBy('user_id') as $userId => $rows) {
            $first = $rows->first();

            if ($rows->count() === 1) {
                $this->send([(int) $userId], 'task.assigned', $first['task'], $first['by']);

                continue;
            }

            $subProjects = $rows->map(fn (array $row) => $row['task']->sub_project_id)->unique();
            $this->sendData([(int) $userId], 'task.assigned_many', $first['by'], [
                'count' => $rows->count(),
                'project' => self::place($first['task'])['project'],
                'sub_project' => $subProjects->count() === 1 ? self::place($first['task'])['sub_project'] : null,
                'sub_projects' => $subProjects->count(),
            ]);
        }

        return $result;
    }

    /**
     * People who were just put on a task. A proposal is not work yet, so nobody added to one is told until a lead
     * approves it.
     *
     * @param  list<int>  $userIds
     */
    public function assigned(Task $task, array $userIds, ?User $by): void
    {
        if ($by === null || $userIds === [] || in_array($task->status, [TaskStatus::Proposed, TaskStatus::Rejected], true)) {
            return;
        }

        if ($this->batch !== null) {
            foreach ($userIds as $userId) {
                if ((int) $userId !== $by->id) {
                    $this->batch[] = ['user_id' => (int) $userId, 'task' => $task, 'by' => $by];
                }
            }

            return;
        }

        $this->send($userIds, 'task.assigned', $task, $by);
    }

    /** A new proposal waits for the lead of its sub project. */
    public function proposed(Task $task, User $by): void
    {
        $this->send($this->leadOf($task), 'task.proposed', $task, $by);
    }

    /** Evidence from every person on the task is in: the lead can review it now. */
    public function readyForReview(Task $task, User $by): void
    {
        if ($task->status === TaskStatus::InReview) {
            $this->send($this->leadOf($task), 'task.ready_for_review', $task, $by);
        }
    }

    /** The lead's review of one person's evidence goes to that person. */
    public function reviewed(Task $task, int $personId, User $by, bool $approved, ?string $note): void
    {
        $this->send([$personId], $approved ? 'task.part_approved' : 'task.changes_requested', $task, $by, ['note' => self::note($note)]);
    }

    /** The lead's decision on a proposal goes to whoever proposed it. */
    public function proposalDecided(Task $task, User $by, bool $approved, ?string $note): void
    {
        $this->send([(int) $task->created_by], $approved ? 'task.proposal_approved' : 'task.proposal_rejected', $task, $by, ['note' => self::note($note)]);
    }

    /** The client's answer, recorded by the lead, goes to everyone on the task (docs/18 section 9.5). */
    public function client(Task $task, User $by, bool $approved, ?string $note): void
    {
        $people = TaskAssignee::query()->where('task_id', $task->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $this->send($people, $approved ? 'task.client_approved' : 'task.client_changes', $task, $by, ['note' => self::note($note)]);
    }

    /** @return array{task: array{id: int, title: string}, project: ?array{id: int, name: string}, sub_project: ?array{id: int, name: string}} */
    public static function place(Task $task): array
    {
        $task->loadMissing(['project', 'subProject']);

        return [
            'task' => ['id' => $task->id, 'title' => $task->title],
            'project' => $task->project ? ['id' => $task->project->id, 'name' => $task->project->name] : null,
            'sub_project' => $task->subProject ? ['id' => $task->subProject->id, 'name' => $task->subProject->name] : null,
        ];
    }

    /** @return list<int> */
    private function leadOf(Task $task): array
    {
        $task->loadMissing('subProject');
        $lead = $task->subProject?->lead_user_id;

        return $lead === null ? [] : [(int) $lead];
    }

    private static function note(?string $note): ?string
    {
        $note = $note === null ? '' : trim($note);

        return $note === '' ? null : Str::limit($note, self::NOTE_LENGTH);
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $extra
     */
    private function send(array $userIds, string $kind, Task $task, User $by, array $extra = []): void
    {
        $this->sendData($userIds, $kind, $by, [...self::place($task), ...$extra]);
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $data
     */
    private function sendData(array $userIds, string $kind, User $by, array $data): void
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $userIds)), [$by->id]));

        if ($ids === []) {
            return;
        }

        $people = User::query()->active()->whereIn('id', $ids)->get();

        if ($people->isNotEmpty()) {
            Notification::send($people, new TaskNotification($kind, [...$data, 'by' => ['id' => $by->id, 'name' => $by->displayName()]]));
        }
    }
}
