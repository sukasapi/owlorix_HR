<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\TaskAssignee;

/** The projects a person works in: as a member, on one of the tasks, or leading a sub project. */
class ProjectCircle
{
    /**
     * @param  list<int>  $userIds
     * @return array<int, list<int>> every requested id is a key; project ids without order
     */
    public function idsOf(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $circles = array_fill_keys($userIds, []);

        $rows = collect()
            ->concat(ProjectMember::query()->whereIn('user_id', $userIds)->get(['user_id', 'project_id']))
            ->concat(SubProject::query()->whereIn('lead_user_id', $userIds)->get(['lead_user_id as user_id', 'project_id']))
            ->concat(TaskAssignee::query()
                ->join('tasks', 'tasks.id', '=', 'task_assignees.task_id')
                ->whereNull('tasks.deleted_at')
                ->whereIn('task_assignees.user_id', $userIds)
                ->distinct()
                ->get(['task_assignees.user_id', 'tasks.project_id']));

        foreach ($rows as $row) {
            $circles[(int) $row->user_id][(int) $row->project_id] = true;
        }

        return array_map(fn (array $projects) => array_keys($projects), $circles);
    }
}
