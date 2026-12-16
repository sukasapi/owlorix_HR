<?php

namespace App\Modules\Projects\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Projects\Models\TaskWorkSession;

/** The task each person's timer runs on now ("sedang mengerjakan"): title, project, and since when. */
class RunningTasks
{
    /**
     * @param  list<int>  $userIds
     * @return array<int, array{id: int, title: string, project_id: int, project: ?string, started_at: ?string}> only people with a running timer
     */
    public function of(array $userIds): array
    {
        return TaskWorkSession::query()
            ->whereIn('user_id', $userIds)
            ->whereNull('ended_at')
            ->with(['task' => fn ($q) => $q->select('id', 'title', 'project_id')->with('project:id,name')])
            ->get()
            ->filter(fn (TaskWorkSession $session) => $session->task !== null)
            ->mapWithKeys(fn (TaskWorkSession $session) => [(int) $session->user_id => [
                'id' => $session->task->id,
                'title' => $session->task->title,
                'project_id' => (int) $session->task->project_id,
                'project' => $session->task->project?->name,
                'started_at' => Time::iso($session->started_at),
            ]])
            ->all();
    }
}
