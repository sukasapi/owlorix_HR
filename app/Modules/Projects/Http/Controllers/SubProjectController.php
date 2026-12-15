<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskPriority;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Http\Requests\StageStepsRequest;
use App\Modules\Projects\Http\Requests\SubProjectRequest;
use App\Modules\Projects\Http\Requests\TaskRequest;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Services\HourBudget;
use App\Modules\Projects\Services\PartFields;
use App\Modules\Projects\Services\StageTasks;
use App\Modules\Projects\Services\TaskNotifier;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sub projects inside a project, and the task list of one sub project (docs/13). In a project with a type a sub
 * project has a kind (Aset, Shot) whose stages its tasks use, and creating one can make its stage tasks at once
 * (docs/18).
 */
class SubProjectController extends Controller
{
    public function show(Request $request, Project $project, SubProject $subProject, HourBudget $budgets, StageTasks $stageTasks): Response
    {
        Gate::authorize('view', $project);

        $user = $request->user();
        $subProject->load(['lead', 'part.stages', 'part.fields']);
        $isLead = Gate::allows('lead', $subProject);

        $tasks = Task::query()
            ->withLoggedMinutes()
            ->with(['stage', 'assignees', 'creator'])
            ->where('sub_project_id', $subProject->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (Task $task) => TaskPresenter::row($task, $user));

        // Budget numbers only reach people with projects.budget; for everyone else the key is absent (docs/14 3.3)
        $budget = HourBudget::canSee($user)
            ? ['budget' => HourBudget::view($subProject->budget_minutes, $budgets->loggedForSubProject($subProject->id))]
            : [];

        $canCreateTask = Gate::allows('createTask', $subProject);

        return Inertia::render('projects/SubProject', [
            ...$budget,
            'project' => ['id' => $project->id, 'name' => $project->name, 'code' => $project->code, 'status' => $project->status->value],
            'sub_project' => TaskPresenter::subProject($subProject),
            'tasks' => $tasks,
            'can' => [
                'manage' => Gate::allows('update', $subProject),
                'lead' => $isLead,
                'reorder' => $isLead,
                'create_task' => $canCreateTask,
                'propose_task' => Gate::allows('proposeTask', $subProject),
                'budget' => HourBudget::canSee($user),
            ],
            'stages' => TaskPresenter::stageOptions(),
            'people' => $isLead || $canCreateTask ? TaskPresenter::assigneeOptions($project->id) : [],
            // Stages of the kind with no task yet, offered to the lead as "Tambah tahap"
            'missing_stages' => $canCreateTask
                ? $stageTasks->missing($subProject)->map(fn (PipelineStage $s) => [...TaskPresenter::stage($s), 'optional' => (bool) $s->pivot?->is_optional])->values()
                : [],
            'parts' => Gate::allows('update', $subProject) ? self::partOptions($project) : [],
            'part_locked' => $subProject->tasks()->withTrashed()->exists(),
            'max_assignees' => TaskRequest::MAX_ASSIGNEES,
            'leads' => Gate::allows('update', $subProject) ? $this->leadOptions() : [],
            'statuses' => array_map(fn (ProjectStatus $s) => $s->value, ProjectStatus::cases()),
            'task_statuses' => array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases()),
            'priorities' => array_map(fn (TaskPriority $p) => $p->value, TaskPriority::cases()),
            'viewer_id' => $user->id,
        ]);
    }

    /**
     * One sub project per name, each with a task for every chosen stage of its kind. One name opens the new sub
     * project; several go back to the project's list.
     */
    public function store(SubProjectRequest $request, Project $project, Auditor $auditor, StageTasks $stageTasks, TaskNotifier $notifier): RedirectResponse
    {
        Gate::authorize('create', [SubProject::class, $project]);

        $data = $request->validated();
        $this->ensureLead($data['lead_user_id'] ?? null);

        $items = $request->items();
        $budget = HourBudget::submitted($request->user(), $data) ? HourBudget::minutesFromHours($data['budget_hours']) : null;
        $part = isset($data['part_id']) ? ProjectTypePart::query()->with(['stages', 'fields'])->find($data['part_id']) : null;
        $fields = $part?->fields ?? collect();
        $group = filled($data['group_name'] ?? null) ? trim($data['group_name']) : null;
        $steps = self::stepMap($data['steps'] ?? []);
        $stages = ($part?->stages ?? collect())->filter(fn (PipelineStage $stage) => $steps->has($stage->id))->values();

        // One notification per assigned person for the whole batch, not one per task (docs/19 section 2)
        [$created, $taskCount] = DB::transaction(fn () => $notifier->batch(function () use ($request, $project, $data, $items, $budget, $part, $fields, $group, $stages, $steps, $auditor, $stageTasks) {
            self::lockType($project, $part?->project_type_id);
            $created = [];
            $taskCount = 0;

            foreach ($items as $item) {
                $values = PartFields::clean($item['values'], $fields);
                $subProject = $project->subProjects()->create([
                    'part_id' => $part?->id,
                    'group_name' => $group,
                    'name' => $item['name'],
                    'description' => $item['description'] ?? ($data['description'] ?? null),
                    'field_values' => $values === [] ? null : $values,
                    'status' => $data['status'],
                    'lead_user_id' => $data['lead_user_id'] ?? null,
                    'due_date' => $data['due_date'] ?? null,
                    'budget_minutes' => $budget,
                ]);
                $auditor->record('sub_project.created', $subProject, null, [
                    'project_id' => $project->id,
                    'part_id' => $subProject->part_id,
                    'group_name' => $subProject->group_name,
                    'name' => $subProject->name,
                    'field_values' => $subProject->field_values,
                    'lead_user_id' => $subProject->lead_user_id,
                    'budget_minutes' => $subProject->budget_minutes,
                ]);
                $taskCount += $stageTasks->create($subProject, $stages, $steps->all(), $request->user());
                $created[] = $subProject;
            }

            return [$created, $taskCount];
        }));

        if (count($created) === 1) {
            return redirect()->route('projects.sub.show', [$project, $created[0]])
                ->with('status', trans_choice('projects::messages.sub_created_tasks', $taskCount, ['name' => $created[0]->name, 'count' => $taskCount]));
        }

        return redirect()->route('projects.show', [$project, 'bagian' => 'subs'])
            ->with('status', __('projects::messages.subs_created', ['count' => count($created), 'tasks' => $taskCount]));
    }

    /** Makes a task for each chosen stage of the kind that has none yet. */
    public function addStages(StageStepsRequest $request, Project $project, SubProject $subProject, StageTasks $stageTasks, TaskNotifier $notifier): RedirectResponse
    {
        Gate::authorize('createTask', $subProject);

        $steps = self::stepMap($request->validated('steps'));

        $count = DB::transaction(fn () => $notifier->batch(function () use ($request, $subProject, $steps, $stageTasks) {
            // Two leads adding at once must not both make the same stage's task. The kind is read again under the
            // lock: validation loaded it earlier, and it may have changed since (allowed while there are no tasks).
            SubProject::query()->whereKey($subProject->id)->lockForUpdate()->first();
            $subProject->refresh();
            $stages = $stageTasks->missing($subProject)->filter(fn (PipelineStage $stage) => $steps->has($stage->id))->values();

            return $stageTasks->create($subProject, $stages, $steps->all(), $request->user());
        }));

        return back()->with('status', trans_choice('projects::messages.stage_tasks_added', $count, ['count' => $count]));
    }

    public function update(SubProjectRequest $request, Project $project, SubProject $subProject, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('update', $subProject);

        $data = $request->validated();
        $this->ensureLead($data['lead_user_id'] ?? null);

        $setBudget = HourBudget::submitted($request->user(), $data);

        DB::transaction(function () use ($subProject, $data, $setBudget, $auditor) {
            // SubProjectRequest refuses a new kind once tasks exist; read that again under the lock that task creation takes
            $partId = isset($data['part_id']) ? (int) $data['part_id'] : null;

            if ($partId !== $subProject->part_id) {
                $newPart = $partId !== null ? ProjectTypePart::query()->find($partId) : null;
                self::lockType($subProject->project, $newPart?->project_type_id);
                SubProject::query()->whereKey($subProject->id)->lockForUpdate()->first();

                if (Task::query()->withTrashed()->where('sub_project_id', $subProject->id)->exists()) {
                    throw ValidationException::withMessages(['part_id' => __('projects::messages.sub_part_locked')]);
                }
            }

            $before = $subProject->only(['part_id', 'group_name', 'name', 'field_values', 'description', 'status', 'lead_user_id', 'due_date', 'budget_minutes']);
            $fields = $partId !== null ? ProjectTypePart::query()->with('fields')->find($partId)?->fields ?? collect() : collect();
            // A form without the field keeps what is there; values are checked against the (new) kind either way
            $values = PartFields::clean(array_key_exists('values', $data) ? $data['values'] : $subProject->field_values, $fields);
            $group = array_key_exists('group_name', $data) ? $data['group_name'] : $subProject->group_name;
            $subProject->forceFill([
                'part_id' => $partId,
                'group_name' => filled($group) ? trim($group) : null,
                'name' => $data['name'],
                'field_values' => $values === [] ? null : $values,
                'description' => $data['description'] ?? null,
                'status' => $data['status'],
                'lead_user_id' => $data['lead_user_id'] ?? null,
                'due_date' => $data['due_date'] ?? null,
            ]);

            if ($setBudget) {
                $subProject->budget_minutes = HourBudget::minutesFromHours($data['budget_hours']);
            }

            $subProject->save();
            $auditor->record('sub_project.updated', $subProject, [
                ...$before,
                'status' => $before['status']?->value,
                'due_date' => $before['due_date']?->format('Y-m-d'),
            ], [
                'part_id' => $subProject->part_id,
                'group_name' => $subProject->group_name,
                'name' => $subProject->name,
                'field_values' => $subProject->field_values,
                'description' => $subProject->description,
                'status' => $subProject->status->value,
                'lead_user_id' => $subProject->lead_user_id,
                'due_date' => $subProject->due_date?->format('Y-m-d'),
                'budget_minutes' => $subProject->budget_minutes,
            ]);
        });

        return back()->with('status', __('projects::messages.sub_updated', ['name' => $subProject->name]));
    }

    /**
     * Kinds of sub project the project's type offers, with their stages, for the create and edit forms.
     *
     * @return list<array<string, mixed>>
     */
    public static function partOptions(Project $project): array
    {
        if ($project->project_type_id === null) {
            return [];
        }

        return ProjectTypePart::query()->with(['stages', 'fields'])->where('project_type_id', $project->project_type_id)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (ProjectTypePart $part) => TaskPresenter::typePart($part))
            ->values()->all();
    }

    /**
     * Locks the project row, which a type change locks too (ProjectController::update), and refuses a kind that no
     * longer belongs to the project's type: someone may have changed the type after this form was validated.
     */
    private static function lockType(Project $project, ?int $partTypeId): void
    {
        $locked = Project::query()->whereKey($project->id)->lockForUpdate()->first();

        if ($partTypeId !== null && $locked?->project_type_id !== $partTypeId) {
            throw ValidationException::withMessages(['part_id' => __('projects::messages.sub_part_unknown')]);
        }
    }

    /**
     * stage id => assignee id (or null) from the validated `steps`.
     *
     * @param  array<int, array{stage_id: int, assignee_id?: int|null}>  $steps
     * @return Collection<int, int|null>
     */
    private static function stepMap(array $steps): Collection
    {
        return collect($steps)->mapWithKeys(fn (array $step) => [(int) $step['stage_id'] => isset($step['assignee_id']) ? (int) $step['assignee_id'] : null]);
    }

    /** A lead decides proposals and reviews evidence, so it must be someone who manages projects. */
    private function ensureLead(?int $userId): void
    {
        if ($userId === null) {
            return;
        }

        $lead = User::query()->find($userId);

        if ($lead === null || ! $lead->hasPermission(Permission::ManageProjects)) {
            throw ValidationException::withMessages(['lead_user_id' => __('projects::messages.lead_needs_manage')]);
        }
    }

    /** @return list<array{id: int, name: string, username: string}> */
    private function leadOptions(): array
    {
        return User::query()->active()->permission(Permission::ManageProjects->value)->orderBy('name')->get(['id', 'name', 'nickname', 'username'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->displayName(), 'username' => $u->username])
            ->values()->all();
    }
}
