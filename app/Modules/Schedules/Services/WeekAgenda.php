<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\ProjectMilestone;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Services\MyTasks;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Schedules\Models\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The week board on Hari ini (docs/21): what is late, then today and the six days after it, then the person's own
 * tasks without a due date. Items are tasks, milestones, sub projects, and jadwal, each with its PIC.
 *
 * Scope `mine`: tasks the person works on, sub projects they lead, milestones of projects they are a member of, and
 * jadwal they are PIC of or that are for everyone. Scope `all`: everything in the projects the person is part of
 * (member, on a task, or leading a sub project), or in every open project for people who oversee projects, plus
 * every jadwal (owner, 2026-12-15: jadwal are seen by the whole studio).
 */
class WeekAgenda
{
    public const DAYS = 7;

    public const OVERDUE_LIMIT = 30;

    public const DAY_LIMIT = 40;

    public const UNDATED_LIMIT = 5;

    /** Upper bound per kind and query, so one busy week cannot make the page heavy; `capped` says when it was hit. */
    public const FETCH_CAP = 400;

    private const PRIORITY_RANK = ['urgent' => 0, 'high' => 1, 'normal' => 2, 'low' => 3];

    private const KIND_RANK = ['schedule' => 0, 'milestone' => 1, 'sub_project' => 2, 'task' => 3];

    /** @return array<string, mixed> */
    public function build(User $user, string $scope, ?CarbonImmutable $now = null): array
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone(Time::zone())->startOfDay();
        $today = $local->toDateString();
        $until = $local->addDays(self::DAYS - 1)->toDateString();
        $mine = $scope !== 'all';
        $studio = ! $mine && $user->hasPermission(Permission::OverseeProjects);

        $projects = $this->projectScope($user, $mine, $studio);
        $capped = false;

        $late = collect();
        $week = collect();

        foreach ([$this->tasks($user, $mine, $projects, $today, $until), $this->milestones($user, $mine, $projects, $until), $this->subProjects($user, $mine, $projects, $until)] as [$rows, $hitCap]) {
            $capped = $capped || $hitCap;
            foreach ($rows as $item) {
                ($item['date'] < $today ? $late : $week)->push($item);
            }
        }

        [$schedules, $hitCap] = $this->schedules($user, $mine, $today, $until);
        $capped = $capped || $hitCap;
        $week = $week->concat($schedules);

        $late = $late->sortBy([['date', 'asc'], fn ($a, $b) => $this->rank($a) <=> $this->rank($b)])->values();

        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $date = $local->addDays($i)->toDateString();
            $items = $week->where('date', $date)->sort(fn ($a, $b) => $this->rank($a) <=> $this->rank($b))->values();
            $days[] = ['date' => $date, 'items' => $items->take(self::DAY_LIMIT)->all(), 'total' => $items->count()];
        }

        return [
            'scope' => $mine ? 'mine' : 'all',
            'studio' => $studio,
            'today' => $today,
            'until' => $until,
            'overdue' => ['items' => $late->take(self::OVERDUE_LIMIT)->all(), 'total' => $late->count()],
            'days' => $days,
            'undated' => $mine ? $this->undated($user) : null,
            'capped' => $capped,
            'can_manage' => $user->hasPermission(Permission::ManageSchedules),
        ];
    }

    /**
     * Projects the scope reads from: a subquery of ids, or null for every project. Deleted projects never count;
     * finished ones only count for the person's own work.
     */
    private function projectScope(User $user, bool $mine, bool $studio): Builder
    {
        $query = Project::query()->select('projects.id');

        if ($mine) {
            return $query;
        }

        $query->where('projects.status', '!=', ProjectStatus::Done->value);

        if ($studio) {
            return $query;
        }

        return $query->where(fn ($q) => $q
            ->whereIn('projects.id', ProjectMember::query()->select('project_id')->where('user_id', $user->id))
            ->orWhereIn('projects.id', Task::query()->select('project_id')->whereIn('id', TaskAssignee::query()->select('task_id')->where('user_id', $user->id)))
            ->orWhereIn('projects.id', SubProject::query()->select('project_id')->where('lead_user_id', $user->id)));
    }

    /** @return array{0: Collection<int, array<string, mixed>>, 1: bool} */
    private function tasks(User $user, bool $mine, Builder $projects, string $today, string $until): array
    {
        $rows = Task::query()
            ->with(['project:id,name,code', 'subProject:id,project_id,name', 'assignees'])
            ->whereIn('tasks.status', MyTasks::OPEN)
            ->whereNotNull('tasks.due_date')
            ->where('tasks.due_date', '<=', $until)
            ->whereIn('tasks.project_id', $projects)
            ->when($mine, fn ($q) => $q->whereIn('tasks.id', TaskAssignee::query()->select('task_id')->where('user_id', $user->id)))
            // Late ones first, so a cap drops the far end of the week rather than the oldest late work
            ->orderBy('tasks.due_date')
            ->orderBy('tasks.id')
            ->limit(self::FETCH_CAP + 1)
            ->get();

        $items = $rows->take(self::FETCH_CAP)->map(fn (Task $task) => [
            'kind' => 'task',
            'key' => 'task-'.$task->id,
            'id' => $task->id,
            'title' => $task->title,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'date' => $task->due_date->format('Y-m-d'),
            'project' => $this->place($task->project),
            'sub_project' => $task->subProject ? ['id' => $task->subProject->id, 'name' => $task->subProject->name] : null,
            'people' => $task->assignees->map(fn (User $u) => TaskPresenter::person($u))->values()->all(),
            'href' => route('tasks.show', $task->id, false),
        ]);

        return [$items, $rows->count() > self::FETCH_CAP];
    }

    /** @return array{0: Collection<int, array<string, mixed>>, 1: bool} */
    private function milestones(User $user, bool $mine, Builder $projects, string $until): array
    {
        $rows = ProjectMilestone::query()
            ->with('project:id,name,code')
            ->whereNull('done_at')
            ->where('due_date', '<=', $until)
            ->whereIn('project_id', $projects)
            ->when($mine, fn ($q) => $q->whereIn('project_id', ProjectMember::query()->select('project_id')->where('user_id', $user->id)))
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(self::FETCH_CAP + 1)
            ->get();

        $items = $rows->take(self::FETCH_CAP)->map(fn (ProjectMilestone $m) => [
            'kind' => 'milestone',
            'key' => 'milestone-'.$m->id,
            'id' => $m->id,
            'title' => $m->name,
            'milestone_kind' => $m->kind->value,
            'date' => $m->due_date->format('Y-m-d'),
            'project' => $this->place($m->project),
            'people' => [],
            'href' => route('projects.show', ['project' => $m->project_id, 'bagian' => 'milestones'], false),
        ]);

        return [$items, $rows->count() > self::FETCH_CAP];
    }

    /** @return array{0: Collection<int, array<string, mixed>>, 1: bool} */
    private function subProjects(User $user, bool $mine, Builder $projects, string $until): array
    {
        $rows = SubProject::query()
            ->with(['project:id,name,code', 'lead'])
            ->where('status', '!=', ProjectStatus::Done->value)
            ->whereNotNull('due_date')
            ->where('due_date', '<=', $until)
            ->whereIn('project_id', $projects)
            ->when($mine, fn ($q) => $q->where('lead_user_id', $user->id))
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(self::FETCH_CAP + 1)
            ->get();

        $items = $rows->take(self::FETCH_CAP)->map(fn (SubProject $sub) => [
            'kind' => 'sub_project',
            'key' => 'sub_project-'.$sub->id,
            'id' => $sub->id,
            'title' => $sub->name,
            'date' => $sub->due_date->format('Y-m-d'),
            'project' => $this->place($sub->project),
            'people' => $sub->lead ? [TaskPresenter::person($sub->lead)] : [],
            'href' => route('projects.sub.show', [$sub->project_id, $sub->id], false),
        ]);

        return [$items, $rows->count() > self::FETCH_CAP];
    }

    /**
     * Jadwal in the window. One that started before today shows on today, marked as running, instead of on every
     * day it covers. Punya saya keeps the ones the person made, so a PM sees what they just added for others.
     *
     * @return array{0: Collection<int, array<string, mixed>>, 1: bool}
     */
    private function schedules(User $user, bool $mine, string $today, string $until): array
    {
        $rows = Schedule::query()
            ->with(['type', 'project:id,name,code', 'people'])
            ->overlapping($today, $until)
            ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', Project::query()->select('id')))
            ->when($mine, fn ($q) => $q->where(fn ($w) => $w
                ->whereDoesntHave('people')
                ->orWhere('created_by', $user->id)
                ->orWhereHas('people', fn ($p) => $p->where('users.id', $user->id))))
            ->orderBy('starts_on')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::FETCH_CAP + 1)
            ->get();

        $items = $rows->take(self::FETCH_CAP)->map(function (Schedule $schedule) use ($today) {
            $startsOn = $schedule->starts_on->format('Y-m-d');

            return [
                ...SchedulePresenter::row($schedule),
                'date' => max($startsOn, $today),
                'ongoing' => $startsOn < $today,
            ];
        });

        return [$items, $rows->count() > self::FETCH_CAP];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} the person's open tasks without a due date */
    private function undated(User $user): array
    {
        $query = MyTasks::toDoQuery($user)->whereNull('tasks.due_date');

        $items = (clone $query)
            ->with(['project:id,name,code', 'subProject:id,project_id,name', 'assignees'])
            ->limit(self::UNDATED_LIMIT)
            ->get()
            ->map(fn (Task $task) => [
                'kind' => 'task',
                'key' => 'task-'.$task->id,
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'date' => null,
                'project' => $this->place($task->project),
                'sub_project' => $task->subProject ? ['id' => $task->subProject->id, 'name' => $task->subProject->name] : null,
                'people' => $task->assignees->map(fn (User $u) => TaskPresenter::person($u))->values()->all(),
                'href' => route('tasks.show', $task->id, false),
            ])
            ->values()
            ->all();

        return ['items' => $items, 'total' => (clone $query)->reorder()->count()];
    }

    /** @return array{id: int, name: string, code: ?string}|null */
    private function place(?Project $project): ?array
    {
        return $project ? ['id' => $project->id, 'name' => $project->name, 'code' => $project->code] : null;
    }

    /**
     * Order inside one day: jadwal first (timed ones by their start, then all-day ones), then milestones, sub
     * projects, and tasks by priority. Ties go by title.
     *
     * @param  array<string, mixed>  $item
     */
    private function rank(array $item): string
    {
        $kind = self::KIND_RANK[$item['kind']];
        $within = match ($item['kind']) {
            'schedule' => ($item['ongoing'] ?? false) ? '0' : ($item['starts_at'] ? '1'.$item['starts_at'] : '2'),
            'task' => (string) (self::PRIORITY_RANK[$item['priority']] ?? 9),
            default => '0',
        };

        return $kind.'|'.$within.'|'.mb_strtolower($item['title']);
    }
}
