<?php

namespace App\Modules\Projects\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\TaskPriority;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One task per stage for a sub project (docs/18 section 5), so a lead fills a new Shot or Aset in one step instead of
 * typing each task. Tasks are named "<stage> <sub project>", start as todo with the sub project's due date, need
 * evidence like any lead task, wait for the client when the kind says so, and go to the end of the list in pipeline
 * order. Runs inside the caller's transaction.
 */
class StageTasks
{
    public function __construct(
        private readonly TaskParts $parts,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  Collection<int, PipelineStage>  $stages  in pipeline order
     * @param  array<int, int|null>  $assigneeByStage  stage id => user id (or null for nobody yet)
     * @return int how many tasks were made
     */
    public function create(SubProject $subProject, Collection $stages, array $assigneeByStage, User $by): int
    {
        $position = (int) Task::query()->where('sub_project_id', $subProject->id)->lockForUpdate()->max('position');

        foreach ($stages as $stage) {
            $task = Task::query()->create([
                'project_id' => $subProject->project_id,
                'sub_project_id' => $subProject->id,
                'stage_id' => $stage->id,
                'title' => Str::limit($stage->name.' '.$subProject->name, 160, ''),
                'status' => TaskStatus::Todo,
                'priority' => TaskPriority::Normal,
                'position' => ++$position,
                'created_by' => $by->id,
                'due_date' => $subProject->due_date?->format('Y-m-d'),
                'evidence_required' => true,
                // The kind decides whether the client approves this stage after the lead (docs/18 section 9.5)
                'client_review' => (bool) ($stage->pivot?->client_review ?? false),
            ]);

            $assignee = $assigneeByStage[$stage->id] ?? null;
            $this->parts->sync($task, $assignee ? [$assignee] : [], $by, audit: false);

            $this->auditor->record('task.created', $task, null, [
                'sub_project_id' => $subProject->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'assignee_ids' => $this->parts->ids($task),
                'stage_id' => $task->stage_id,
                'source' => 'stage_steps',
            ]);
        }

        return $stages->count();
    }

    /**
     * Stages of the sub project's kind that have no task yet (rejected proposals do not count), in pipeline order.
     * A stage that was switched off stays on the kind for older tasks but gets no new task, like in TaskRequest.
     *
     * @return Collection<int, PipelineStage>
     */
    public function missing(SubProject $subProject): Collection
    {
        $subProject->loadMissing('part.stages');
        $used = Task::query()
            ->where('sub_project_id', $subProject->id)
            ->where('status', '!=', TaskStatus::Rejected)
            ->whereNotNull('stage_id')
            ->pluck('stage_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return ($subProject->part?->stages ?? collect())
            ->filter(fn (PipelineStage $stage) => $stage->is_active && ! in_array($stage->id, $used, true))
            ->values();
    }
}
