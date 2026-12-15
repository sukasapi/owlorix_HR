<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Auth\ImposterSession;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Team;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Models\TaskSubmission;
use App\Modules\Projects\Models\TaskWorkSession;
use App\Modules\Projects\Models\WorkActivityLog;
use App\Modules\Projects\Notifications\TaskNotification;
use App\Modules\Projects\Services\TaskParts;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

// docs/19: the bell. Notifications about tasks, the person's week and next tasks, and for Team Lead and up what the
// team should do first.

beforeEach(function () {
    // Wednesday 25 November 2026, 10:00 in Jakarta: the week runs Monday 23 to Sunday 29
    $this->travelTo(CarbonImmutable::parse('2026-11-25 03:00:00', 'UTC'));

    $this->lead = userWithRole(Role::TeamLead);
    $this->rani = userWithRole(Role::Employee);
    $this->bayu = userWithRole(Role::Employee);

    $this->project = Project::query()->create(['name' => 'DOWIE EPS 002', 'status' => ProjectStatus::Active, 'project_type_id' => projectTypeId('Serial / film animasi')]);
    foreach ([$this->rani, $this->bayu] as $member) {
        ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $member->id, 'assigned_at' => now()]);
    }
    $this->sub = $this->project->subProjects()->create(['name' => 'SC01_SH01', 'status' => ProjectStatus::Active, 'lead_user_id' => $this->lead->id]);
});

/** @param  list<User>  $people */
function inboxTask($test, string $title, array $people = [], array $state = []): Task
{
    $task = Task::query()->create([
        'project_id' => $test->project->id,
        'sub_project_id' => $test->sub->id,
        'title' => $title,
        'status' => TaskStatus::Todo,
        'priority' => 'normal',
        'created_by' => $test->lead->id,
        'evidence_required' => true,
    ]);
    $part = $state['part'] ?? PartStatus::Open;
    unset($state['part']);
    $task->forceFill($state)->save();

    foreach ($people as $person) {
        TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $person->id, 'part_status' => $part, 'assigned_by' => $test->lead->id, 'assigned_at' => now()]);
    }

    return $task;
}

/** @return list<string> notification kinds the person got, oldest first */
function kindsFor(User $user): array
{
    return DatabaseNotification::query()->where('notifiable_id', $user->id)->orderBy('created_at')->pluck('type')->all();
}

function lastNotice(User $user): DatabaseNotification
{
    return DatabaseNotification::query()->where('notifiable_id', $user->id)->latest()->firstOrFail();
}

function notify(User $user, string $kind, array $data = []): DatabaseNotification
{
    $user->notify(new TaskNotification($kind, $data));

    return lastNotice($user);
}

describe('notifications', function () {
    it('tells the people a lead puts on a task, but not the lead', function () {
        $this->actingAs($this->lead)
            ->post(route('projects.tasks.store', [$this->project, $this->sub]), ['title' => 'Layout SC01_SH01', 'priority' => 'normal', 'assignee_ids' => [$this->rani->id, $this->bayu->id, $this->lead->id]])
            ->assertSessionHasNoErrors();

        expect(kindsFor($this->rani))->toBe(['task.assigned'])
            ->and(kindsFor($this->bayu))->toBe(['task.assigned'])
            ->and(kindsFor($this->lead))->toBe([]);

        $data = lastNotice($this->rani)->data;
        expect($data['task']['title'])->toBe('Layout SC01_SH01')
            ->and($data['project']['name'])->toBe('DOWIE EPS 002')
            ->and($data['sub_project']['name'])->toBe('SC01_SH01')
            ->and($data['by']['id'])->toBe($this->lead->id);
    });

    it('leaves out people who are no longer active', function () {
        $this->bayu->forceFill(['status' => UserStatus::Left])->save();
        $task = inboxTask($this, 'Animasi SC01_SH01');

        app(TaskParts::class)->sync($task, [$this->rani->id, $this->bayu->id], $this->lead);

        expect(kindsFor($this->rani))->toBe(['task.assigned'])->and(kindsFor($this->bayu))->toBe([]);
    });

    it('sends one notification per person when a lead makes many tasks at once', function () {
        $part = ProjectTypePart::query()->where('project_type_id', $this->project->project_type_id)->where('name', 'Shot')->firstOrFail();
        $layout = PipelineStage::query()->where('name', 'Layout')->value('id');
        $animasi = PipelineStage::query()->where('name', 'Animasi')->value('id');

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [
            'part_id' => $part->id,
            'items' => [['name' => 'SC02_SH01'], ['name' => 'SC02_SH02'], ['name' => 'SC02_SH03']],
            'status' => 'active',
            'lead_user_id' => $this->lead->id,
            'steps' => [['stage_id' => $layout, 'assignee_id' => $this->rani->id], ['stage_id' => $animasi, 'assignee_id' => $this->bayu->id]],
        ])->assertSessionHasNoErrors();

        expect(kindsFor($this->rani))->toBe(['task.assigned_many'])
            ->and(lastNotice($this->rani)->data['count'])->toBe(3)
            ->and(lastNotice($this->rani)->data['sub_projects'])->toBe(3)
            ->and(kindsFor($this->bayu))->toBe(['task.assigned_many']);

        // One sub project with one task for the person reads like any assignment
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [
            'part_id' => $part->id,
            'name' => 'SC03_SH01',
            'status' => 'active',
            'steps' => [['stage_id' => $layout, 'assignee_id' => $this->rani->id]],
        ])->assertSessionHasNoErrors();

        // The clock is frozen, so both share a timestamp: compare without order
        expect(kindsFor($this->rani))->toEqualCanonicalizing(['task.assigned_many', 'task.assigned']);
    });

    it('tells the lead about a proposal and the proposer about the decision', function () {
        $this->actingAs($this->rani)
            ->post(route('projects.tasks.store', [$this->project, $this->sub]), ['title' => 'Cleanup lipsync', 'priority' => 'normal'])
            ->assertSessionHasNoErrors();
        $task = Task::query()->latest('id')->firstOrFail();

        expect(kindsFor($this->lead))->toBe(['task.proposed'])->and(kindsFor($this->rani))->toBe([]);

        $this->actingAs($this->lead)->post(route('tasks.decide', $task), ['decision' => 'reject', 'note' => 'Sudah masuk di tugas Animasi.'])->assertSessionHasNoErrors();

        expect(kindsFor($this->rani))->toBe(['task.proposal_rejected'])
            ->and(lastNotice($this->rani)->data['note'])->toBe('Sudah masuk di tugas Animasi.');
    });

    it('tells the lead once all evidence is in, and each person about their review', function () {
        $task = inboxTask($this, 'Animasi SC01_SH01', [$this->rani, $this->bayu]);
        $send = fn (User $person) => $this->actingAs($person)->post(route('tasks.submit', $task), ['note' => 'Blocking selesai.', 'evidence_url' => 'https://drive.example/'.$person->id]);

        $send($this->rani)->assertSessionHasNoErrors();
        expect(kindsFor($this->lead))->toBe([]);

        $send($this->bayu)->assertSessionHasNoErrors();
        expect(kindsFor($this->lead))->toBe(['task.ready_for_review']);

        $fromRani = TaskSubmission::query()->where('task_id', $task->id)->where('submitted_by', $this->rani->id)->firstOrFail();
        $fromBayu = TaskSubmission::query()->where('task_id', $task->id)->where('submitted_by', $this->bayu->id)->firstOrFail();
        $this->actingAs($this->lead)->post(route('tasks.review', $task), ['submission_id' => $fromRani->id, 'decision' => 'changes', 'note' => 'Kaki kiri sliding.'])->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('tasks.review', $task), ['submission_id' => $fromBayu->id, 'decision' => 'approve'])->assertSessionHasNoErrors();

        expect(kindsFor($this->rani))->toBe(['task.changes_requested'])
            ->and(lastNotice($this->rani)->data['note'])->toBe('Kaki kiri sliding.')
            ->and(kindsFor($this->bayu))->toBe(['task.part_approved']);
    });

    it('tells everyone on the task about the client answer', function () {
        $task = inboxTask($this, 'Storyboard EPS 002', [$this->rani, $this->bayu], ['status' => TaskStatus::Done, 'client_review' => true, 'completed_at' => now(), 'part' => PartStatus::Approved]);

        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'changes', 'note' => 'Klien minta close up di panel 3.'])->assertSessionHasNoErrors();

        expect(kindsFor($this->rani))->toBe(['task.client_changes'])->and(kindsFor($this->bayu))->toBe(['task.client_changes']);
    });
});

describe('the panel', function () {
    it('lists only the person own notifications, unread first counted', function () {
        $task = inboxTask($this, 'Layout SC01_SH01');
        notify($this->rani, 'task.assigned', ['task' => ['id' => $task->id, 'title' => $task->title]]);
        notify($this->bayu, 'task.assigned', ['task' => ['id' => $task->id, 'title' => $task->title]]);

        $this->actingAs($this->rani)->getJson(route('inbox.show'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.kind', 'task.assigned')
            ->assertJsonPath('notifications.0.read', false)
            ->assertJsonPath('team', null);

        $this->actingAs($this->rani)->get(route('my-day'))->assertInertia(fn ($page) => $page->where('inbox_unread', 1));
        $this->actingAs($this->rani)->getJson(route('inbox.count'))->assertExactJson(['unread' => 1]);
    });

    it('opens a notification, marks it read, and refuses someone else notification', function () {
        $task = inboxTask($this, 'Layout SC01_SH01');
        $mine = notify($this->rani, 'task.assigned', ['task' => ['id' => $task->id, 'title' => $task->title]]);
        $theirs = notify($this->bayu, 'task.assigned', ['task' => ['id' => $task->id, 'title' => $task->title]]);

        $this->actingAs($this->rani)->post(route('inbox.open', $theirs->id))->assertNotFound();
        expect($theirs->fresh()->read_at)->toBeNull();

        $this->actingAs($this->rani)->post(route('inbox.open', $mine->id))->assertRedirect(route('tasks.show', $task));
        expect($mine->fresh()->read_at)->not->toBeNull();
    });

    it('sends a notification about a deleted task to Tugas saya', function () {
        $task = inboxTask($this, 'Layout SC01_SH01');
        $notice = notify($this->rani, 'task.assigned', ['task' => ['id' => $task->id, 'title' => $task->title]]);
        $task->delete();

        $this->actingAs($this->rani)->post(route('inbox.open', $notice->id))->assertRedirect(route('projects.mine'));
    });

    it('marks all as read, but not while an admin views as the person', function () {
        config(['owlorix.imposter.enabled' => true]);
        $admin = userWithRole(Role::Superadmin);
        $first = notify($this->rani, 'task.assigned');
        $second = notify($this->rani, 'task.part_approved');

        $this->actingAs($this->rani)->withSession([ImposterSession::KEY => $admin->id])->post(route('inbox.open', $first->id))->assertRedirect();
        $this->actingAs($this->rani)->withSession([ImposterSession::KEY => $admin->id])->post(route('inbox.read-all'))->assertRedirect();
        expect($first->fresh()->read_at)->toBeNull()->and($second->fresh()->read_at)->toBeNull();

        $this->flushSession();
        $this->actingAs($this->rani)->post(route('inbox.read-all'))->assertRedirect();
        expect($first->fresh()->read_at)->not->toBeNull()->and($second->fresh()->read_at)->not->toBeNull();
    });

    it('needs a signed-in person', function () {
        $this->getJson(route('inbox.show'))->assertUnauthorized();
        $this->post(route('inbox.read-all'))->assertRedirect(route('sign-in'));
    });
});

describe('the Tugas tab', function () {
    it('shows the person week and the tasks to open next', function () {
        $late = inboxTask($this, 'Layout terlambat', [$this->rani], ['due_date' => '2026-11-20']);
        $dueFriday = inboxTask($this, 'Animasi Jumat', [$this->rani], ['due_date' => '2026-11-27']);
        $revision = inboxTask($this, 'Animasi revisi', [$this->rani], ['status' => TaskStatus::ChangesRequested, 'part' => PartStatus::ChangesRequested]);
        inboxTask($this, 'Sudah dikirim', [$this->rani], ['status' => TaskStatus::InReview, 'part' => PartStatus::Submitted]);
        inboxTask($this, 'Selesai Selasa', [$this->rani], ['status' => TaskStatus::Done, 'due_date' => '2026-11-24', 'completed_at' => '2026-11-24 08:00:00', 'part' => PartStatus::Approved]);
        inboxTask($this, 'Selesai minggu lalu', [$this->rani], ['status' => TaskStatus::Done, 'completed_at' => '2026-11-20 08:00:00', 'part' => PartStatus::Approved]);
        inboxTask($this, 'Punya Bayu', [$this->bayu], ['due_date' => '2026-11-26']);
        $from = CarbonImmutable::parse('2026-11-24 02:00:00', 'UTC');
        WorkActivityLog::query()->create(['user_id' => $this->rani->id, 'project_id' => $this->project->id, 'task_id' => $dueFriday->id, 'description' => 'Blocking', 'started_at' => $from, 'ended_at' => $from->addMinutes(90), 'evidence_url' => 'https://drive.example/blocking']);

        $mine = $this->actingAs($this->rani)->getJson(route('inbox.show'))->assertOk()->json('mine');

        expect($mine['week'])->toBe(['start' => '2026-11-23', 'end' => '2026-11-29'])
            ->and($mine['open'])->toBe(4)
            ->and($mine['overdue'])->toBe(1)
            ->and($mine['due_week'])->toBe(2)
            ->and($mine['due_week_done'])->toBe(1)
            ->and($mine['done_week'])->toBe(1)
            ->and($mine['logged_minutes'])->toBe(90)
            ->and($mine['to_do'])->toBe(3)
            // A revision first, then the nearest due date; sent work waits for the lead, so it is not listed
            ->and(collect($mine['next'])->pluck('id')->all())->toBe([$revision->id, $late->id, $dueFriday->id]);
    });
});

describe('the Tim tab', function () {
    it('puts team tasks in the owner order, each under its first reason', function () {
        $team = Team::query()->create(['name' => 'Animasi', 'lead_user_id' => $this->lead->id]);
        $team->members()->attach([$this->rani->id, $this->bayu->id]);

        $overdue = inboxTask($this, 'Lewat dan tinggi', [$this->rani], ['status' => TaskStatus::InProgress, 'due_date' => '2026-11-20', 'priority' => 'high']);
        $proposal = inboxTask($this, 'Usulan Rani', [], ['status' => TaskStatus::Proposed, 'created_by' => $this->rani->id]);
        $urgent = inboxTask($this, 'Mendesak', [$this->bayu], ['priority' => 'urgent']);
        $soon = inboxTask($this, 'Tenggat Jumat', [$this->rani], ['due_date' => '2026-11-27']);
        $nobody = inboxTask($this, 'Belum ada orang');
        $quiet = inboxTask($this, 'Diam', [$this->bayu], ['status' => TaskStatus::InProgress]);
        DB::table('tasks')->where('id', $quiet->id)->update(['updated_at' => '2026-11-20 03:00:00']);
        inboxTask($this, 'Masih lama', [$this->rani], ['due_date' => '2026-12-20']);
        inboxTask($this, 'Selesai Bayu', [$this->bayu], ['status' => TaskStatus::Done, 'completed_at' => '2026-11-24 08:00:00', 'part' => PartStatus::Approved]);
        TaskWorkSession::query()->create(['task_id' => $urgent->id, 'user_id' => $this->bayu->id, 'started_at' => now()->subMinutes(20)]);

        $team = $this->actingAs($this->lead)->getJson(route('inbox.show'))->assertOk()->json('team');

        expect(collect($team['priorities'])->map(fn ($row) => [$row['id'], $row['reason']])->all())->toBe([
            [$overdue->id, 'overdue'],
            [$proposal->id, 'decision'],
            [$urgent->id, 'urgent'],
            [$soon->id, 'due_soon'],
            [$nobody->id, 'unassigned'],
            [$quiet->id, 'quiet'],
        ])
            ->and($team['flagged'])->toBe(6)
            ->and($team['reason_counts'])->toBe(['overdue' => 1, 'decision' => 1, 'urgent' => 1, 'due_soon' => 1, 'unassigned' => 1, 'quiet' => 1])
            ->and($team['studio'])->toBeFalse()
            ->and($team['empty_reason'])->toBeNull();

        // Rani has the past due task, so she comes first
        expect(collect($team['people'])->map(fn ($row) => [$row['person']['id'], $row['open'], $row['overdue'], $row['done_week'], $row['working']])->all())->toBe([
            [$this->rani->id, 3, 1, 0, false],
            [$this->bayu->id, 2, 0, 1, true],
        ])
            ->and($team['totals'])->toBe(['open' => 5, 'overdue' => 1, 'done_week' => 1]);
    });

    it('shows the studio to a project manager and nothing to a lead without a team or sub project', function () {
        inboxTask($this, 'Lewat', [$this->rani], ['due_date' => '2026-11-20']);

        $team = $this->actingAs(userWithRole(Role::ProjectManager))->getJson(route('inbox.show'))->json('team');
        expect($team['studio'])->toBeTrue()->and($team['reason_counts']['overdue'])->toBe(1);

        $alone = $this->actingAs(userWithRole(Role::TeamLead))->getJson(route('inbox.show'))->json('team');
        expect($alone['empty_reason'])->toBe('no_team_or_sub_project')->and($alone['priorities'])->toBe([]);
    });
});
