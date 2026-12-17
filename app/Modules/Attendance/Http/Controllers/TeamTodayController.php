<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\ShiftReview;
use App\Modules\Attendance\Services\ShiftReviews;
use App\Modules\Attendance\Services\TeamBoard;
use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Services\RunningTasks;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tim hari ini (docs/01 4.2.6): who is clocked in, in overtime, quiet, or out right now. The page polls the `board`
 * and `location_reviews` props every 30 seconds. Quiet PC detail is shown here because the page is Management only (3.6.4).
 */
class TeamTodayController extends Controller
{
    public function __invoke(Request $request, TeamBoard $board, RunningTasks $runningTasks, ShiftReviews $reviews): Response
    {
        $data = $board->for($request->user());
        $data['board']['people'] = $this->withRunningTasks($data['board']['people'], $runningTasks);

        return Inertia::render('team-today/Index', [
            'scope' => $data['scope'],
            'board' => $data['board'],
            'location_reviews' => $this->locationReviews($request->user(), $reviews),
        ]);
    }

    /**
     * Shifts marked for where they were worked that still wait for a look, for whoever may tick them off (D31, W9).
     *
     * @return list<array<string, mixed>>|null null for a viewer without that permission
     */
    private function locationReviews(User $viewer, ShiftReviews $reviews): ?array
    {
        if (! $viewer->hasPermission(Permission::ReviewLocation)) {
            return null;
        }

        return $reviews->waitingFor($viewer)
            ->map(fn (ShiftReview $review) => [
                'id' => $review->id,
                'flag' => $review->flag->value,
                'user_id' => $review->shift->user_id,
                'name' => $review->shift->user?->name,
                'initials' => $review->shift->user?->initials(),
                'work_date' => $review->shift->work_date,
                'clock_in_at' => Time::iso($review->shift->clock_in_at),
                'clock_out_at' => Time::iso($review->shift->clock_out_at),
            ])
            ->all();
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
