<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\MilestoneKind;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMilestone;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Models\TaskSubmission;
use Carbon\CarbonImmutable;

// docs/18 section 4: where each project stands, on the project list and the project page.

beforeEach(function () {
    // 2026-11-27 10:00 in Jakarta
    $this->travelTo(CarbonImmutable::parse('2026-11-27 03:00:00', 'UTC'));
    $this->lead = userWithRole(Role::TeamLead);
    $this->member = userWithRole(Role::Employee);
});

function trackedProject(string $name, ProjectStatus $status = ProjectStatus::Active): Project
{
    return Project::query()->create(['name' => $name, 'status' => $status, 'project_type_id' => projectTypeId('Iklan / komersial')]);
}

function trackedTask(Project $project, string $status, ?string $due = null, ?string $stage = null, ?int $assignee = null): Task
{
    $sub = $project->subProjects()->firstOrCreate(['name' => 'Umum'], ['status' => ProjectStatus::Active]);
    $task = Task::query()->create([
        'project_id' => $project->id, 'sub_project_id' => $sub->id, 'title' => 'Tugas '.$status, 'status' => $status,
        'priority' => 'normal', 'created_by' => User::query()->min('id'), 'due_date' => $due,
        'stage_id' => $stage ? PipelineStage::query()->where('name', $stage)->value('id') : null,
    ]);

    if ($assignee) {
        TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $assignee, 'part_status' => 'open', 'assigned_at' => now()]);
    }

    return $task;
}

function summaryOf($test, Project $project): array
{
    $summary = null;
    $test->actingAs($test->lead)->get(route('projects.index'))
        ->assertOk()
        ->assertInertia(function ($page) use (&$summary, $project) {
            $summary = collect($page->toArray()['props']['projects'])->firstWhere('id', $project->id)['summary'];
        });

    return $summary;
}

describe('condition', function () {
    it('is late when an open task passed its due date, even if a milestone is soon', function () {
        $project = trackedProject('Telat');
        trackedTask($project, 'in_progress', '2026-11-26');
        trackedTask($project, 'done', '2026-11-20');
        ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Review', 'kind' => MilestoneKind::ClientReview, 'due_date' => '2026-11-30']);

        expect(summaryOf($this, $project))->toMatchArray(['condition' => 'late', 'overdue' => 1, 'tasks_total' => 2, 'tasks_done' => 1, 'tasks_open' => 1]);
    });

    it('is late when an open milestone passed its date', function () {
        $project = trackedProject('Milestone telat');
        trackedTask($project, 'todo', '2026-12-20');
        ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Kirim', 'kind' => MilestoneKind::Delivery, 'due_date' => '2026-11-25']);

        expect(summaryOf($this, $project))->toMatchArray(['condition' => 'late', 'overdue' => 0, 'milestones_overdue' => 1]);
    });

    it('needs attention when the next milestone is within 7 days', function () {
        $project = trackedProject('Segera');
        trackedTask($project, 'todo', '2026-12-20');
        ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Lewat', 'kind' => MilestoneKind::Internal, 'due_date' => '2026-11-01', 'done_at' => now()]);
        ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Review animatic', 'kind' => MilestoneKind::ClientReview, 'due_date' => '2026-12-04']);

        $summary = summaryOf($this, $project);
        expect($summary['condition'])->toBe('attention')
            ->and($summary['next_milestone'])->toMatchArray(['name' => 'Review animatic', 'days_until' => 7, 'status' => 'soon']);
    });

    it('is on track, empty, or done otherwise; proposals and rejected tasks do not count', function () {
        $fine = trackedProject('Aman');
        trackedTask($fine, 'todo', '2026-12-20');
        ProjectMilestone::query()->create(['project_id' => $fine->id, 'name' => 'Nanti', 'kind' => MilestoneKind::Delivery, 'due_date' => '2026-12-05']);

        $empty = trackedProject('Kosong');
        trackedTask($empty, 'proposed', '2026-11-01');
        trackedTask($empty, 'rejected', '2026-11-01');

        $done = trackedProject('Selesai', ProjectStatus::Done);
        trackedTask($done, 'todo', '2026-11-01');

        expect(summaryOf($this, $fine)['condition'])->toBe('on_track')
            ->and(summaryOf($this, $empty))->toMatchArray(['condition' => 'empty', 'tasks_total' => 0, 'proposed' => 1, 'overdue' => 0])
            ->and(summaryOf($this, $done)['condition'])->toBe('done');
    });

    it('counts open tasks without anyone on them and those waiting for review, and names the current stage', function () {
        $project = trackedProject('Tahap');
        trackedTask($project, 'todo', null, 'Lighting');
        trackedTask($project, 'in_review', null, 'Animasi', $this->member->id);
        trackedTask($project, 'done', null, 'Layout', $this->member->id);

        expect(summaryOf($this, $project))->toMatchArray(['unassigned' => 1, 'review' => 1])
            ->and(summaryOf($this, $project)['current_stage']['name'])->toBe('Animasi');
    });
});

describe('project page', function () {
    it('sends the summary, the tasks without rejected ones, the type with its kinds, and what waits for the viewer', function () {
        $project = trackedProject('Halaman');
        $sub = $project->subProjects()->create(['name' => 'Shot 010', 'status' => ProjectStatus::Active, 'lead_user_id' => $this->lead->id]);
        $review = Task::query()->create(['project_id' => $project->id, 'sub_project_id' => $sub->id, 'title' => 'Animasi', 'status' => TaskStatus::InReview, 'priority' => 'normal', 'created_by' => $this->lead->id]);
        TaskAssignee::query()->create(['task_id' => $review->id, 'user_id' => $this->member->id, 'part_status' => 'submitted', 'assigned_at' => now()]);
        TaskSubmission::query()->create(['task_id' => $review->id, 'submitted_by' => $this->member->id, 'note' => 'Sudah dikerjakan semua', 'review_status' => 'pending']);
        Task::query()->create(['project_id' => $project->id, 'sub_project_id' => $sub->id, 'title' => 'Ditolak', 'status' => TaskStatus::Rejected, 'priority' => 'normal', 'created_by' => $this->member->id]);

        $this->actingAs($this->lead)->get(route('projects.show', $project))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('projects/Show')
                ->where('summary.review', 1)
                ->has('tasks', 1)
                ->where('tasks.0.sub_project_id', $sub->id)
                ->where('waiting_ids', [$review->id])
                ->where('project.type.name', 'Iklan / komersial')
                ->has('project.type.parts', 4)
                ->where('project.type.parts.2.name', 'Shot')
                ->where('type_locked', false)
                ->has('types', 4));

        // Someone who is not the lead sees the same tasks but nothing waits for them
        $this->actingAs($this->member)->get(route('projects.show', $project))
            ->assertInertia(fn ($page) => $page->where('waiting_ids', [])->where('types', [])->where('assignee_options', []));
    });

    it('lists the type name on the project list', function () {
        $project = trackedProject('Daftar');

        $this->actingAs($this->member)->get(route('projects.index'))
            ->assertInertia(fn ($page) => $page->where('projects.0.type_name', 'Iklan / komersial')->where('projects.0.id', $project->id)->where('types', []));
    });
});
