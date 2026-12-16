<?php

namespace App\Modules\Schedules\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Schedules\Http\Requests\ScheduleRequest;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Services\MeetingLinks;
use App\Modules\Schedules\Services\MeetingRooms;
use App\Modules\Schedules\Services\SchedulePresenter;
use App\Modules\Shared\Audit\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Jadwal (docs/21): Project Managers, Project Directors, and Superadmin add, change, and delete them from the board on
 * Hari ini or from a project's Jadwal tab. Both pages read their lists as JSON, so the forms answer with a redirect
 * back and the page asks for the list again.
 */
class ScheduleController extends Controller
{
    /** Jadwal past their last day that the project tab still lists, newest first. */
    public const PAST_LIMIT = 10;

    public function store(ScheduleRequest $request, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('create', Schedule::class);

        $schedule = DB::transaction(function () use ($request, $auditor) {
            $schedule = Schedule::query()->create([...$request->row(), 'created_by' => $request->user()->id]);
            $schedule->people()->sync($request->peopleIds());
            $auditor->record('schedule.created', $schedule, null, $this->snapshot($schedule));

            return $schedule;
        });

        return back()->with('status', __('schedules::messages.created', ['name' => $schedule->title]));
    }

    public function update(ScheduleRequest $request, Schedule $schedule, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('update', $schedule);

        DB::transaction(function () use ($request, $schedule, $auditor) {
            $before = $this->snapshot($schedule);
            $schedule->forceFill($request->row())->save();
            $schedule->people()->sync($request->peopleIds());
            $auditor->record('schedule.updated', $schedule, $before, $this->snapshot($schedule->refresh()));
        });

        return back()->with('status', __('schedules::messages.updated', ['name' => $schedule->title]));
    }

    public function destroy(Schedule $schedule, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('delete', $schedule);

        DB::transaction(function () use ($schedule, $auditor) {
            $auditor->record('schedule.deleted', $schedule, $this->snapshot($schedule), null);
            $schedule->delete();
        });

        return back()->with('status', __('schedules::messages.deleted', ['name' => $schedule->title]));
    }

    /**
     * What the form offers: active kinds, projects that are not finished, and active people. The form adds an
     * entry's own kind, project, and people when they are no longer offered, so editing never drops them.
     */
    public function options(MeetingRooms $rooms, MeetingLinks $links): JsonResponse
    {
        Gate::authorize('create', Schedule::class);

        return response()->json([
            'types' => ScheduleType::query()->where('is_active', true)->orderBy('name')->get()->map(fn (ScheduleType $t) => $t->toOption())->values(),
            'projects' => Project::query()
                ->where('status', '!=', ProjectStatus::Done->value)
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code])
                ->values(),
            'people' => User::query()
                ->active()
                ->orderBy('name')
                ->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->displayName(),
                    'username' => $u->username,
                    'initials' => $u->initials(),
                    'photo_url' => $u->photoUrl(),
                    'active' => $u->status === UserStatus::Active,
                ])
                ->values(),
            'rooms' => array_map(fn (array $room) => ['id' => $room['id'], 'name' => $room['name'], 'service' => $room['service']], $rooms->open()),
            'domains' => $links->domains(),
        ]);
    }

    /** The Jadwal tab of a project: what is coming or running, then the latest ones that are over. */
    public function forProject(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('viewAny', Schedule::class);

        $today = CarbonImmutable::now(Time::zone())->toDateString();
        $base = fn () => Schedule::query()->with(SchedulePresenter::WITH)->where('project_id', $project->id);
        $row = fn (Schedule $schedule) => SchedulePresenter::row($schedule, $request->user());

        return response()->json([
            'upcoming' => $base()->where('ends_on', '>=', $today)->orderBy('starts_on')->orderBy('starts_at')->orderBy('id')->get()->map($row)->values(),
            'past' => $base()->where('ends_on', '<', $today)->orderByDesc('ends_on')->orderByDesc('id')->limit(self::PAST_LIMIT)->get()->map($row)->values(),
            'today' => $today,
            'can_manage' => Gate::allows('create', Schedule::class),
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(Schedule $schedule): array
    {
        return [
            'type' => $schedule->type?->name,
            'project_id' => $schedule->project_id,
            'title' => $schedule->title,
            'starts_on' => $schedule->starts_on?->format('Y-m-d'),
            'ends_on' => $schedule->ends_on?->format('Y-m-d'),
            'starts_at' => Time::iso($schedule->starts_at),
            'ends_at' => Time::iso($schedule->ends_at),
            'note' => $schedule->note,
            'meeting_room' => $schedule->room()->value('name'),
            'meeting_url' => $schedule->meeting_url,
            'people' => $schedule->people()->pluck('users.id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
        ];
    }
}
