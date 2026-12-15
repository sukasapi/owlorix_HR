<?php

namespace App\Modules\Inbox\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Monitoring\Services\WorkScope;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Services\MyTasks;
use App\Modules\Projects\Services\TaskInbox;
use App\Modules\Projects\Services\TaskPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Tugas tab of the bell panel (docs/19 section 3): one person's week in numbers and the tasks to open next.
 * The week runs Monday to Sunday in studio time, like Beban kerja.
 */
class MyWork
{
    public const NEXT_LIMIT = 5;

    public function __construct(private readonly TaskInbox $inbox) {}

    /** @return array<string, mixed> */
    public function build(User $user, ?CarbonImmutable $now = null): array
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone(Time::zone());
        $today = $local->toDateString();
        $monday = $local->startOfDay()->subDays($local->dayOfWeekIso - 1);
        $sunday = $monday->addDays(6)->toDateString();
        $range = [Time::db($monday), Time::db($monday->addWeek())];

        $mine = fn (): Builder => Task::query()
            ->whereIn('tasks.id', TaskAssignee::query()->select('task_id')->where('user_id', $user->id))
            ->whereNotIn('tasks.status', array_map(fn (TaskStatus $s) => $s->value, WorkScope::NOT_WORK));
        $open = fn (): Builder => $mine()->whereIn('tasks.status', MyTasks::OPEN);
        $dueThisWeek = fn (): Builder => $mine()->whereBetween('tasks.due_date', [$monday->toDateString(), $sunday]);

        $toDo = MyTasks::toDoQuery($user);
        $next = (clone $toDo)
            ->with(['project', 'subProject', 'stage', 'assignees', 'creator'])
            ->limit(self::NEXT_LIMIT)
            ->get()
            ->map(fn (Task $task) => TaskPresenter::rowWithPlace($task, $user))
            ->values()
            ->all();

        $seconds = DB::table('work_activity_logs')
            ->whereNull('deleted_at')
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $range[0])
            ->where('started_at', '<', $range[1])
            ->selectRaw('coalesce(sum(timestampdiff(second, started_at, ended_at)), 0) as seconds')
            ->value('seconds');

        return [
            'week' => ['start' => $monday->toDateString(), 'end' => $sunday],
            'open' => $open()->count(),
            'overdue' => $open()->whereNotNull('tasks.due_date')->where('tasks.due_date', '<', $today)->count(),
            'due_week' => $dueThisWeek()->count(),
            'due_week_done' => $dueThisWeek()->where('tasks.status', TaskStatus::Done)->count(),
            'done_week' => $mine()->where('tasks.status', TaskStatus::Done)->where('tasks.completed_at', '>=', $range[0])->where('tasks.completed_at', '<', $range[1])->count(),
            'logged_minutes' => intdiv((int) $seconds, 60),
            'next' => $next,
            // The order of the list has no place in a count (and strict SQL modes refuse it)
            'to_do' => (clone $toDo)->reorder()->count(),
            'decisions' => $this->inbox->decisionsWaitingFor($user),
        ];
    }
}
