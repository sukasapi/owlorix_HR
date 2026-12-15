<?php

namespace App\Modules\Inbox\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Monitoring\Services\WorkScope;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskWorkSession;
use App\Modules\Projects\Services\MyTasks;
use App\Modules\Projects\Services\TaskInbox;
use App\Modules\Projects\Services\TaskPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The Tim tab of the bell panel (docs/19 section 4), for Team Lead and up: the tasks to look at first and each
 * person's week. Whose work it covers follows Monitor kerja (WorkScope): the studio for PM, PD and Superadmin, the
 * members of the teams they lead plus the sub projects they lead for a Team Lead.
 *
 * A task gets the first reason that fits, in this order (owner, 2026-11-27): past due, waiting for the viewer's
 * decision, urgent or high priority, due within SOON_DAYS, nobody on it, no activity for QUIET_DAYS while in progress.
 */
class TeamFocus
{
    public const REASONS = ['overdue', 'decision', 'urgent', 'due_soon', 'unassigned', 'quiet'];

    public const LIMIT = 8;

    public const PEOPLE_LIMIT = 12;

    public const SOON_DAYS = 3;

    public const QUIET_DAYS = 3;

    public function __construct(
        private readonly WorkScope $scope,
        private readonly TaskInbox $inbox,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $viewer, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $local = $now->setTimezone(Time::zone());

        return [
            'studio' => $this->scope->isStudio($viewer),
            'empty_reason' => $this->scope->emptyReason($viewer),
            ...$this->priorities($viewer, $local),
            ...$this->people($viewer, $local),
        ];
    }

    /** @return array{priorities: list<array<string, mixed>>, reason_counts: array<string, int>, flagged: int} */
    private function priorities(User $viewer, CarbonImmutable $local): array
    {
        $today = $local->toDateString();
        $soon = $local->addDays(self::SOON_DAYS)->toDateString();
        $quietSince = Time::db($local->subDays(self::QUIET_DAYS));
        $decisions = $this->inbox->waitingQuery($viewer)?->select('tasks.id');
        $inScope = $this->scope->taskQuery($viewer)->whereIn('tasks.status', MyTasks::OPEN)->select('tasks.id');

        // Open work in scope, plus whatever waits for the viewer's decision (a proposal is not work yet, so the scope
        // leaves it out)
        $base = fn (): Builder => Task::query()->where(fn (Builder $w) => $w
            ->whereIn('tasks.id', $inScope)
            ->when($decisions !== null, fn (Builder $d) => $d->orWhereIn('tasks.id', $decisions)));

        $rules = [
            'overdue' => fn (Builder $q) => $q->whereNotNull('tasks.due_date')->where('tasks.due_date', '<', $today),
            'decision' => fn (Builder $q) => $decisions === null ? $q->whereRaw('1 = 0') : $q->whereIn('tasks.id', $decisions),
            'urgent' => fn (Builder $q) => $q->whereIn('tasks.priority', ['urgent', 'high']),
            'due_soon' => fn (Builder $q) => $q->whereNotNull('tasks.due_date')->whereBetween('tasks.due_date', [$today, $soon]),
            'unassigned' => fn (Builder $q) => $q->whereNotExists(fn (QueryBuilder $a) => $a->selectRaw('1')->from('task_assignees')->whereColumn('task_assignees.task_id', 'tasks.id')),
            'quiet' => fn (Builder $q) => $q
                ->whereIn('tasks.status', [TaskStatus::InProgress->value, TaskStatus::ChangesRequested->value])
                ->where('tasks.updated_at', '<', $quietSince)
                ->whereNotExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('task_work_sessions')
                    ->whereColumn('task_work_sessions.task_id', 'tasks.id')
                    ->where(fn (QueryBuilder $w) => $w->whereNull('task_work_sessions.ended_at')->orWhere('task_work_sessions.ended_at', '>=', $quietSince)))
                ->whereNotExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('task_submissions')
                    ->whereColumn('task_submissions.task_id', 'tasks.id')
                    ->where('task_submissions.created_at', '>=', $quietSince)),
        ];

        $picked = [];
        $counts = [];
        $earlier = [];

        foreach (self::REASONS as $reason) {
            $query = $base()->where(fn (Builder $q) => $rules[$reason]($q));

            // Each task counts once, under the first reason that fits
            foreach ($earlier as $rule) {
                $query->whereNot(fn (Builder $q) => $rule($q));
            }

            $counts[$reason] = (clone $query)->count();
            $room = self::LIMIT - count($picked);

            if ($counts[$reason] > 0 && $room > 0) {
                $rows = $query
                    ->with(['project', 'subProject', 'stage', 'assignees', 'creator'])
                    ->orderByRaw("FIELD(tasks.priority, 'urgent', 'high', 'normal', 'low')")
                    ->orderByRaw('tasks.due_date is null, tasks.due_date')
                    ->orderBy('tasks.updated_at')
                    ->orderBy('tasks.id')
                    ->limit($room)
                    ->get();

                foreach ($rows as $task) {
                    $picked[] = [...TaskPresenter::rowWithPlace($task, $viewer), 'reason' => $reason];
                }
            }

            $earlier[] = $rules[$reason];
        }

        return ['priorities' => $picked, 'reason_counts' => $counts, 'flagged' => array_sum($counts)];
    }

    /** @return array{people: list<array<string, mixed>>, people_total: int, totals: array{open: int, overdue: int, done_week: int}} */
    private function people(User $viewer, CarbonImmutable $local): array
    {
        $today = $local->toDateString();
        $monday = $local->startOfDay()->subDays($local->dayOfWeekIso - 1);
        $from = Time::db($monday);
        $until = Time::db($monday->addWeek());

        $people = $this->scope->peopleQuery($viewer)->orderBy('name')->orderBy('id')->get(['id', 'name', 'nickname', 'username', 'avatar_path']);
        $ids = $people->modelKeys();

        if ($ids === []) {
            return ['people' => [], 'people_total' => 0, 'totals' => ['open' => 0, 'overdue' => 0, 'done_week' => 0]];
        }

        $open = "'".implode("', '", array_map(fn (TaskStatus $s) => $s->value, MyTasks::OPEN))."'";
        $counts = DB::table('task_assignees as a')
            ->join('tasks as t', 't.id', '=', 'a.task_id')
            ->whereNull('t.deleted_at')
            ->whereIn('t.project_id', fn (QueryBuilder $q) => $q->select('id')->from('projects')->whereNull('deleted_at'))
            ->whereIn('t.sub_project_id', fn (QueryBuilder $q) => $q->select('id')->from('sub_projects')->whereNull('deleted_at'))
            ->whereIn('a.user_id', $ids)
            ->groupBy('a.user_id')
            ->selectRaw("a.user_id, sum(t.status in ($open)) as open_count, sum(t.status in ($open) and t.due_date < ?) as overdue_count, sum(t.status = 'done' and t.completed_at >= ? and t.completed_at < ?) as done_count", [$today, $from, $until])
            ->get()
            ->keyBy('user_id');
        $working = TaskWorkSession::query()->whereIn('user_id', $ids)->whereNull('ended_at')->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $rows = $people->map(function (User $person) use ($counts, $working) {
            $row = $counts->get($person->id);

            return [
                'person' => TaskPresenter::person($person),
                'open' => (int) ($row->open_count ?? 0),
                'overdue' => (int) ($row->overdue_count ?? 0),
                'done_week' => (int) ($row->done_count ?? 0),
                'working' => in_array($person->id, $working, true),
            ];
        });

        // Whoever has the most past due work first, then the most open work
        $sorted = $rows->sortBy(fn (array $r) => [-$r['overdue'], -$r['open'], mb_strtolower($r['person']['name'])])->values();

        return [
            'people' => $sorted->take(self::PEOPLE_LIMIT)->all(),
            'people_total' => $sorted->count(),
            'totals' => [
                'open' => $rows->sum('open'),
                'overdue' => $rows->sum('overdue'),
                'done_week' => $rows->sum('done_week'),
            ],
        ];
    }
}
