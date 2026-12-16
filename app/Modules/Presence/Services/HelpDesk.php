<?php

namespace App\Modules\Presence\Services;

use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Notifications\InboxNotification;
use App\Modules\Organization\Models\Team;
use App\Modules\Presence\Enums\HelpStatus;
use App\Modules\Presence\Models\HelpRequest;
use App\Modules\Projects\Services\ProjectCircle;
use App\Modules\Projects\Services\TaskPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Butuh bantuan: who asked, who helps, and who hears about it. */
class HelpDesk
{
    /** A request nobody took after this long goes to the leads once more */
    public const ESCALATE_AFTER_MINUTES = 30;

    public function __construct(private readonly ProjectCircle $circle) {}

    /**
     * Requests still waiting, oldest first, with the teams and projects that decide who sees them.
     *
     * @return list<array<string, mixed>>
     */
    public function waiting(CarbonImmutable $now): array
    {
        $requests = HelpRequest::query()
            ->waiting($now)
            ->whereHas('user', fn ($q) => $q->active())
            ->with(['user.teams:id', 'taker', 'task.project:id,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($requests->isEmpty()) {
            return [];
        }

        $circles = $this->circle->idsOf($requests->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        return $requests->map(fn (HelpRequest $request) => [
            'id' => $request->id,
            'person' => TaskPresenter::person($request->user),
            'body' => $request->body,
            'status' => $request->status->value,
            'task' => $request->task === null ? null : [
                'id' => $request->task->id,
                'title' => $request->task->title,
                'project_id' => (int) $request->task->project_id,
                'project' => $request->task->project?->name,
            ],
            'taken_by' => TaskPresenter::person($request->taker),
            'created_at' => Time::iso($request->created_at),
            'team_ids' => $request->user->teams->modelKeys(),
            'project_ids' => $request->task === null ? $circles[(int) $request->user_id] : [(int) $request->task->project_id],
        ])->all();
    }

    /** Requests this person could answer, for the count next to the menu item. One query while nobody asks. */
    public function countFor(User $user): int
    {
        $open = array_filter(
            $this->waiting(CarbonImmutable::now()),
            fn (array $r) => $r['status'] === HelpStatus::Open->value && $r['person']['id'] !== $user->id,
        );

        if ($open === []) {
            return 0;
        }

        $viewer = Viewer::of($user);

        return count(array_filter($open, fn (array $r) => $viewer->seesHelp($r['person']['id'], $r['team_ids'], $r['project_ids'])));
    }

    /** Whether this person is among those a request is for. */
    public function isFor(HelpRequest $request, User $user): bool
    {
        $row = collect($this->waiting(CarbonImmutable::now()))->firstWhere('id', $request->id);

        return $row !== null && Viewer::of($user)->seesHelp($row['person']['id'], $row['team_ids'], $row['project_ids']);
    }

    /** @return HelpRequest|null null when the person already has one waiting */
    public function ask(User $user, string $body, ?int $taskId): ?HelpRequest
    {
        $now = CarbonImmutable::now();

        $request = DB::transaction(function () use ($user, $body, $taskId, $now) {
            // The person's own row is locked, so two clicks at once cannot both pass the check below
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            if (HelpRequest::query()->where('user_id', $user->id)->waiting($now)->exists()) {
                return null;
            }

            return HelpRequest::query()->create([
                'user_id' => $user->id,
                'task_id' => $taskId,
                'body' => $body,
                'status' => HelpStatus::Open,
                'created_at' => $now,
            ]);
        });

        if ($request !== null) {
            $this->tellLeads('help.asked', $request);
            StudioSnapshot::forget();
        }

        return $request;
    }

    /** The first of two people who press at the same moment takes it; the other gets false. */
    public function take(HelpRequest $request, User $helper): bool
    {
        $taken = HelpRequest::query()
            ->whereKey($request->id)
            ->where('status', HelpStatus::Open)
            ->update(['status' => HelpStatus::Taken, 'taken_by' => $helper->id, 'taken_at' => Time::db(CarbonImmutable::now())]);

        StudioSnapshot::forget();

        if ($taken === 1) {
            Notification::send($request->user, new InboxNotification('help.taken', $this->data($request, $helper)));
        }

        return $taken === 1;
    }

    public function resolve(HelpRequest $request): void
    {
        HelpRequest::query()
            ->whereKey($request->id)
            ->where('status', '!=', HelpStatus::Resolved)
            ->update(['status' => HelpStatus::Resolved, 'resolved_at' => Time::db(CarbonImmutable::now())]);

        StudioSnapshot::forget();
    }

    /** Sends requests nobody took to the leads a second and last time. @return int how many */
    public function escalate(CarbonImmutable $now): int
    {
        $sent = 0;

        $late = HelpRequest::query()
            ->waiting($now)
            ->where('status', HelpStatus::Open)
            ->whereNull('escalated_at')
            ->where('created_at', '<=', Time::db($now->subMinutes(self::ESCALATE_AFTER_MINUTES)))
            ->get();

        foreach ($late as $request) {
            $claimed = HelpRequest::query()
                ->whereKey($request->id)
                ->whereNull('escalated_at')
                ->where('status', HelpStatus::Open)
                ->update(['escalated_at' => Time::db($now)]);

            if ($claimed === 1) {
                $this->tellLeads('help.waiting', $request);
                $sent++;
            }
        }

        return $sent;
    }

    private function tellLeads(string $kind, HelpRequest $request): void
    {
        Notification::send($this->leadsOf($request), new InboxNotification($kind, $this->data($request, $request->user)));
    }

    /**
     * The leads of the person's teams and of the sub project of the task. Without any, whoever oversees projects.
     *
     * @return Collection<int, User>
     */
    private function leadsOf(HelpRequest $request): Collection
    {
        $ids = Team::query()
            ->whereNotNull('lead_user_id')
            ->whereHas('members', fn ($q) => $q->whereKey($request->user_id))
            ->pluck('lead_user_id')
            ->push($request->task?->subProject?->lead_user_id)
            ->filter()
            ->unique();

        $leads = User::query()->active()->whereIn('id', $ids)->whereKeyNot($request->user_id)->get();

        return $leads->isNotEmpty()
            ? $leads
            : User::query()->active()->permission(Permission::OverseeProjects->value)->whereKeyNot($request->user_id)->get();
    }

    /** @return array<string, mixed> */
    private function data(HelpRequest $request, User $by): array
    {
        return [
            'by' => ['id' => $by->id, 'name' => $by->displayName()],
            'body' => $request->body,
            'task' => $request->task === null ? null : ['id' => $request->task->id, 'title' => $request->task->title],
        ];
    }
}
