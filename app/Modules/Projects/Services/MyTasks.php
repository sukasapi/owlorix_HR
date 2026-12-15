<?php

namespace App\Modules\Projects\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * The open tasks one person is on, in the order Tugas saya shows them (docs/15): their own part first (revision
 * asked, still to do, sent, approved), then the task status, then the nearest due date. The bell panel uses the same
 * order for its shortcuts (docs/19), so both say the same thing is next.
 */
class MyTasks
{
    public const OPEN = [TaskStatus::ChangesRequested, TaskStatus::InProgress, TaskStatus::Todo, TaskStatus::InReview];

    /** Parts that still need the person's work; a sent or approved part waits for someone else. */
    public const TO_DO = [PartStatus::ChangesRequested, PartStatus::Open];

    /** @return Builder<Task> */
    public static function openQuery(User $user): Builder
    {
        return Task::query()
            ->select('tasks.*')
            ->join('task_assignees as mine', fn ($j) => $j->on('mine.task_id', '=', 'tasks.id')->where('mine.user_id', '=', $user->id))
            ->whereIn('tasks.status', self::OPEN)
            ->orderByRaw("FIELD(mine.part_status, 'changes_requested', 'open', 'submitted', 'approved')")
            ->orderByRaw("FIELD(tasks.status, 'changes_requested', 'in_progress', 'todo', 'in_review')")
            ->orderByRaw('tasks.due_date is null, tasks.due_date');
    }

    /** @return Builder<Task> open tasks where the person's own part still needs their work */
    public static function toDoQuery(User $user): Builder
    {
        return self::openQuery($user)->whereIn('mine.part_status', array_map(fn (PartStatus $p) => $p->value, self::TO_DO));
    }
}
