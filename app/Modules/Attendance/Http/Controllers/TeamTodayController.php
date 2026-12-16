<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Services\TeamBoard;
use App\Modules\Projects\Services\RunningTasks;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tim hari ini (docs/01 4.2.6): who is clocked in, in overtime, quiet, or out right now. The page polls the `board`
 * prop every 30 seconds. Quiet PC detail is shown here because the page is Management only (3.6.4).
 */
class TeamTodayController extends Controller
{
    public function __invoke(Request $request, TeamBoard $board, RunningTasks $runningTasks): Response
    {
        $data = $board->for($request->user());
        $data['board']['people'] = $this->withRunningTasks($data['board']['people'], $runningTasks);

        return Inertia::render('team-today/Index', [
            'scope' => $data['scope'],
            'board' => $data['board'],
        ]);
    }

    /**
     * Adds the task each person's timer is running on ("sedang mengerjakan"), read from the Projects module. Only the
     * title, the project, and since when; the task page has the rest.
     *
     * @param  list<array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    private function withRunningTasks(array $people, RunningTasks $runningTasks): array
    {
        $tasks = $runningTasks->of(array_column($people, 'id'));

        return array_map(fn (array $person) => [
            ...$person,
            'task' => isset($tasks[$person['id']]) ? Arr::except($tasks[$person['id']], 'project_id') : null,
        ], $people);
    }
}
