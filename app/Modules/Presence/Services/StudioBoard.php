<?php

namespace App\Modules\Presence\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Presence\Enums\HelpStatus;
use App\Modules\Schedules\Services\SchedulePresenter;
use Carbon\CarbonImmutable;

/** Digital Studio as one person sees it: the shared snapshot without what is not theirs to see. */
class StudioBoard
{
    public function __construct(private readonly StudioSnapshot $snapshot) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $snapshot = $this->snapshot->get();
        $viewer = Viewer::of($user);
        $now = Time::iso(CarbonImmutable::now());

        $people = array_map(fn (array $person) => $this->person($person, $viewer, $now), $snapshot['people']);
        $help = collect($snapshot['help'])
            ->filter(fn (array $request) => $viewer->seesHelp($request['person']['id'], $request['team_ids'], $request['project_ids']));
        $row = fn (array $request) => $this->helpRow($request, $viewer);
        $setsSchedules = $user->hasPermission(Permission::ManageSchedules);

        return [
            'generated_at' => $snapshot['generated_at'],
            'date' => $snapshot['date'],
            'me' => collect($people)->firstWhere('id', $viewer->id),
            'people' => $people,
            'rooms' => $snapshot['rooms'],
            'agenda' => array_map(fn (array $entry) => [
                ...SchedulePresenter::cut($entry, $viewer->id, $setsSchedules),
                'mine' => collect($entry['people'])->contains('id', $viewer->id),
            ], $snapshot['agenda']),
            'help' => [
                // At most one of their own waits at a time
                'own' => $help->where('person.id', $viewer->id)->map($row)->first(),
                'asking' => $help->where('person.id', '!=', $viewer->id)->where('status', HelpStatus::Open->value)->map($row)->values()->all(),
                'helping' => $help->where('taken_by.id', $viewer->id)->map($row)->values()->all(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<string, mixed>
     */
    private function person(array $person, Viewer $viewer, string $now): array
    {
        $status = $person['status'];

        // The snapshot can be a few seconds old; a status that ended since then is over
        if ($status !== null && $status['until_at'] !== null && $status['until_at'] <= $now) {
            $status = StudioSnapshot::AVAILABLE;
        }

        return [
            'id' => $person['id'],
            'name' => $person['name'],
            'full_name' => $person['full_name'],
            'initials' => $person['initials'],
            'photo_url' => $person['photo_url'],
            'job_title' => $person['job_title'],
            'teams' => $person['teams'],
            'group' => $person['group'],
            'status' => $status,
            'location' => $person['location'],
            'task' => $this->task($person['task'], $person['id'], $person['team_ids'], $viewer),
        ];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private function helpRow(array $request, Viewer $viewer): array
    {
        return [
            'id' => $request['id'],
            'person' => $request['person'],
            'body' => $request['body'],
            'status' => $request['status'],
            'task' => $this->task($request['task'], $request['person']['id'], $request['team_ids'], $viewer),
            'taken_by' => $request['taken_by'],
            'created_at' => $request['created_at'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $task
     * @param  list<int>  $teamIds
     * @return array{id: int, title: string, project: ?string}|null
     */
    private function task(?array $task, int $ownerId, array $teamIds, Viewer $viewer): ?array
    {
        return $task !== null && $viewer->seesTask($ownerId, $teamIds, $task['project_id'])
            ? ['id' => $task['id'], 'title' => $task['title'], 'project' => $task['project']]
            : null;
    }
}
