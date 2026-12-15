<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Enums\MilestoneStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMilestone;
use App\Modules\Projects\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Where each project stands, for the project list and the project page (docs/18 section 4). Counts leave out
 * proposals and rejected tasks, like Monitor kerja. The condition is worked out on read from written rules:
 *
 * - done: the project is marked done.
 * - late: an open task is past its due date, or an open milestone is past its date.
 * - attention: not late, and the next open milestone is due within ProjectMilestone::SOON_DAYS.
 * - empty: no tasks yet.
 * - on_track: everything else.
 */
class ProjectTracker
{
    public const OPEN = [TaskStatus::Todo->value, TaskStatus::InProgress->value, TaskStatus::ChangesRequested->value, TaskStatus::InReview->value];

    /**
     * @param  Collection<int, Project>  $projects
     * @return array<int, array<string, mixed>> keyed by project id
     */
    public function summaries(Collection $projects, CarbonImmutable $today): array
    {
        $ids = $projects->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        $open = "'".implode("','", self::OPEN)."'";
        $date = $today->toDateString();

        $tasks = Task::query()->toBase()
            ->whereIn('tasks.project_id', $ids)
            ->groupBy('tasks.project_id')
            ->selectRaw('tasks.project_id as id')
            ->selectRaw("sum(tasks.status not in ('proposed', 'rejected')) as total")
            ->selectRaw("sum(tasks.status = 'done') as done")
            ->selectRaw("sum(tasks.status in ({$open})) as open")
            ->selectRaw("sum(tasks.status in ({$open}) and tasks.due_date < ?) as overdue", [$date])
            ->selectRaw("sum(tasks.status = 'in_review') as review")
            ->selectRaw("sum(tasks.status = 'proposed') as proposed")
            ->selectRaw("sum(tasks.status = 'done' and tasks.client_review = 1 and tasks.client_approved_at is null) as client_waiting")
            ->selectRaw("sum(tasks.status in ({$open}) and not exists (select 1 from task_assignees ta where ta.task_id = tasks.id)) as unassigned")
            ->get()
            ->keyBy('id');

        $milestones = ProjectMilestone::query()
            ->whereIn('project_id', $ids)
            ->whereNull('done_at')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->groupBy('project_id');

        $stages = $this->currentStages($ids);

        $out = [];

        foreach ($projects as $project) {
            $row = $tasks->get($project->id);
            $counts = [
                'tasks_total' => (int) ($row->total ?? 0),
                'tasks_done' => (int) ($row->done ?? 0),
                'tasks_open' => (int) ($row->open ?? 0),
                'overdue' => (int) ($row->overdue ?? 0),
                'review' => (int) ($row->review ?? 0),
                'proposed' => (int) ($row->proposed ?? 0),
                'unassigned' => (int) ($row->unassigned ?? 0),
                // Finished by the studio, still waiting for the client (docs/18 section 9.5)
                'client_waiting' => (int) ($row->client_waiting ?? 0),
            ];

            /** @var Collection<int, ProjectMilestone> $openMilestones */
            $openMilestones = $milestones->get($project->id, collect());
            $next = $openMilestones->first();
            $lateMilestones = $openMilestones->filter(fn (ProjectMilestone $m) => $m->statusOn($today) === MilestoneStatus::Overdue)->count();

            $out[$project->id] = [
                ...$counts,
                'milestones_overdue' => $lateMilestones,
                'next_milestone' => $next ? TaskPresenter::milestone($next, $today) : null,
                'current_stage' => $stages[$project->id] ?? null,
                'condition' => $this->condition($project, $counts, $lateMilestones, $next, $today),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function summary(Project $project, CarbonImmutable $today): array
    {
        return $this->summaries(collect([$project]), $today)[$project->id];
    }

    /** @param  array<string, int>  $counts */
    private function condition(Project $project, array $counts, int $lateMilestones, ?ProjectMilestone $next, CarbonImmutable $today): string
    {
        return match (true) {
            $project->status === ProjectStatus::Done => 'done',
            $counts['overdue'] > 0 || $lateMilestones > 0 => 'late',
            $next !== null && $next->statusOn($today) === MilestoneStatus::Soon => 'attention',
            $counts['tasks_total'] === 0 => 'empty',
            default => 'on_track',
        };
    }

    /**
     * The earliest pipeline stage that still has open tasks, per project: "where the production is now".
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: int, name: string, phase: string, is_active: bool}>
     */
    private function currentStages(array $ids): array
    {
        $rows = Task::query()->toBase()
            ->whereIn('project_id', $ids)
            ->whereIn('status', self::OPEN)
            ->whereNotNull('stage_id')
            ->distinct()
            ->get(['project_id', 'stage_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $order = PipelineStage::query()->ordered()->get()->values();
        $rank = $order->pluck('id')->flip();
        $byId = $order->keyBy('id');

        return $rows->groupBy('project_id')
            ->map(fn (Collection $group) => $group->sortBy(fn ($r) => $rank[$r->stage_id] ?? PHP_INT_MAX)->first())
            ->map(fn ($r) => TaskPresenter::stage($byId->get($r->stage_id)))
            ->filter()
            ->all();
    }
}
