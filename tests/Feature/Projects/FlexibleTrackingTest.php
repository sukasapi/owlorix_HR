<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Program;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\ProjectTypePartField;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Shared\Audit\AuditLog;

// docs/18 section 9: programs, groups, kind fields, optional stages, and client approval.

function flexStage(string $name): int
{
    return (int) PipelineStage::query()->where('name', $name)->value('id');
}

function flexPart(string $type, string $part): ProjectTypePart
{
    return ProjectTypePart::query()->with(['stages', 'fields'])
        ->where('project_type_id', projectTypeId($type))
        ->where('name', $part)
        ->firstOrFail();
}

function flexField(ProjectTypePart $part, string $label): int
{
    return (int) $part->fields->firstWhere('label', $label)->id;
}

beforeEach(function () {
    $this->lead = userWithRole(Role::TeamLead);
    $this->member = userWithRole(Role::Employee);
    $this->project = Project::query()->create(['name' => 'DOWIE EPS 002', 'status' => ProjectStatus::Active, 'project_type_id' => projectTypeId('Serial / film animasi')]);
    ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $this->member->id, 'assigned_at' => now()]);
    $this->shot = flexPart('Serial / film animasi', 'Shot');
});

describe('seeded studio template', function () {
    it('gives shots the studio stages, FX optional, and duration, render device, and priority fields', function () {
        expect($this->shot->stages->pluck('name')->all())->toBe(['Layout', 'Animasi', 'FX', 'LRC'])
            ->and($this->shot->stages->firstWhere('name', 'FX')->pivot->is_optional)->toBeTruthy()
            ->and($this->shot->stages->firstWhere('name', 'Layout')->pivot->is_optional)->toBeFalsy()
            ->and($this->shot->fields->map(fn ($f) => [$f->label, $f->type, $f->unit])->all())->toBe([['Durasi', 'number', 'f'], ['Render device', 'text', null], ['Prioritas', 'checkbox', null]]);

        $pre = flexPart('Serial / film animasi', 'Pra-produksi');
        expect($pre->stages->pluck('name')->all())->toBe(['Naskah', 'Standar produksi', 'Shotlist', 'Storyboard', 'Animatic', 'Scoring'])
            ->and($pre->stages->filter(fn ($s) => $s->pivot->client_review)->pluck('name')->all())->toBe(['Naskah', 'Shotlist', 'Storyboard', 'Animatic', 'Scoring']);
    });
});

describe('type editor', function () {
    it('saves optional and client stages and the fields of a kind, keeping field ids', function () {
        $type = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));
        $parts = $type->parts()->with(['stages', 'fields'])->get();
        $shot = $parts->firstWhere('name', 'Shot');
        $duration = $shot->fields->firstWhere('label', 'Durasi');

        $payload = $parts->map(fn (ProjectTypePart $part) => [
            'id' => $part->id,
            'name' => $part->name,
            'stage_ids' => $part->stageIds(),
            'optional_ids' => $part->id === $shot->id ? [flexStage('FX'), flexStage('Layout')] : [],
            // An id outside stage_ids is ignored
            'client_ids' => $part->id === $shot->id ? [flexStage('LRC'), flexStage('Naskah')] : [],
            'fields' => $part->id === $shot->id ? [
                ['id' => $duration->id, 'label' => 'Durasi shot', 'type' => 'number', 'unit' => 'frame'],
                ['label' => 'Kamera', 'type' => 'select', 'options' => ['Statis', ' Pan ', '', 'Pan']],
            ] : [],
        ])->all();

        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), ['name' => $type->name, 'parts' => $payload])->assertSessionHasNoErrors();

        $shot = ProjectTypePart::query()->with(['stages', 'fields'])->findOrFail($shot->id);
        expect($shot->stages->filter(fn ($s) => $s->pivot->is_optional)->pluck('name')->sort()->values()->all())->toBe(['FX', 'Layout'])
            ->and($shot->stages->filter(fn ($s) => $s->pivot->client_review)->pluck('name')->all())->toBe(['LRC'])
            ->and($shot->fields->pluck('label')->all())->toBe(['Durasi shot', 'Kamera'])
            ->and($shot->fields[0]->id)->toBe($duration->id)
            ->and($shot->fields[0]->unit)->toBe('frame')
            ->and($shot->fields[1]->options)->toBe(['Statis', 'Pan'])
            ->and(ProjectTypePartField::query()->where('label', 'Render device')->where('part_id', $shot->id)->exists())->toBeFalse()
            ->and(AuditLog::query()->where('action', 'project_type.updated')->latest('id')->first()->after['parts'][2]['fields'])->toHaveCount(2);
    });

    it('refuses a field from another kind, twin labels, and a choice field without choices', function () {
        $type = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));
        $foreign = flexField($this->shot, 'Durasi');
        $put = fn (array $fields) => $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), [
            'name' => $type->name,
            'parts' => $type->parts()->with('stages')->get()->map(fn (ProjectTypePart $p) => ['id' => $p->id, 'name' => $p->name, 'stage_ids' => $p->stageIds(), 'fields' => $p->name === 'Aset' ? $fields : []])->all(),
        ]);

        $put([['id' => $foreign, 'label' => 'Durasi', 'type' => 'number']])->assertSessionHasErrors('parts.1.fields.0.id');
        $put([['label' => 'Versi', 'type' => 'text'], ['label' => 'versi', 'type' => 'number']])->assertSessionHasErrors('parts.1.fields.1.label');
        $put([['label' => 'Status klien', 'type' => 'select', 'options' => [' ']]])->assertSessionHasErrors('parts.1.fields.0.options');
        $put([['label' => 'Warna', 'type' => 'color']])->assertSessionHasErrors('parts.1.fields.0.type');
    });
});

describe('sub projects from a pasted shot list', function () {
    it('makes one sub project per row with its own values, the shared ones, the group, and stage tasks', function () {
        $duration = flexField($this->shot, 'Durasi');
        $device = flexField($this->shot, 'Render device');
        $priority = flexField($this->shot, 'Prioritas');

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [
            'part_id' => $this->shot->id,
            'group_name' => ' SC01 ',
            'status' => 'active',
            'values' => [$device => 'GARENG'],
            'description' => 'Shot di ruangan Dowie',
            'items' => [
                ['name' => 'SC01_SH01', 'values' => [$duration => 50, $priority => true, 999999 => 'dibuang'], 'description' => 'Ruangan kecil yang hangat'],
                ['name' => 'SC01_SH02', 'values' => [$duration => '55', $device => 'PETRUK']],
            ],
            'steps' => [['stage_id' => flexStage('Layout')], ['stage_id' => flexStage('Animasi')], ['stage_id' => flexStage('LRC')]],
        ])->assertSessionHasNoErrors();

        $subs = SubProject::query()->where('project_id', $this->project->id)->orderBy('id')->get();
        expect($subs->pluck('name')->all())->toBe(['SC01_SH01', 'SC01_SH02'])
            ->and($subs->pluck('group_name')->unique()->all())->toBe(['SC01'])
            ->and($subs[0]->field_values)->toBe([$duration => 50, $device => 'GARENG', $priority => true])
            ->and($subs[1]->field_values)->toBe([$duration => 55, $device => 'PETRUK'])
            ->and($subs[0]->description)->toBe('Ruangan kecil yang hangat')
            ->and($subs[1]->description)->toBe('Shot di ruangan Dowie')
            ->and(Task::query()->where('project_id', $this->project->id)->count())->toBe(6);

        $this->actingAs($this->lead)->get(route('projects.show', $this->project))
            ->assertInertia(fn ($page) => $page->where('sub_projects.0.group_name', 'SC01')
                ->where('sub_projects.0.field_values.'.$duration, 50)
                ->where('project.type.parts.2.fields.0.label', 'Durasi'));
    });

    it('takes up to 100 rows and names the field a bad value is in', function () {
        $duration = flexField($this->shot, 'Durasi');
        $items = collect(range(1, 52))->map(fn ($i) => ['name' => sprintf('SH%03d', $i), 'values' => [$duration => 24]])->all();

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['part_id' => $this->shot->id, 'status' => 'active', 'items' => $items, 'steps' => [['stage_id' => flexStage('Animasi')]]])
            ->assertSessionHasNoErrors();
        expect(SubProject::query()->where('project_id', $this->project->id)->count())->toBe(52);

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['part_id' => $this->shot->id, 'status' => 'active', 'items' => [['name' => 'SH900', 'values' => [$duration => '50f']]]])
            ->assertSessionHasErrors('items.0.values.'.$duration);
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['part_id' => $this->shot->id, 'status' => 'active', 'items' => [['name' => 'SH901', 'values' => [$duration => -1]]]])
            ->assertSessionHasErrors('items.0.values.'.$duration);
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['part_id' => $this->shot->id, 'status' => 'active', 'items' => collect(range(1, 101))->map(fn ($i) => ['name' => "X{$i}"])->all()])
            ->assertSessionHasErrors('items');
    });

    it('keeps values on an edit without them and drops the ones the new kind does not have', function () {
        $duration = flexField($this->shot, 'Durasi');
        $sub = $this->project->subProjects()->create(['name' => 'SH010', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'group_name' => 'SC02', 'field_values' => [$duration => 120]]);

        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'SH010', 'status' => 'active', 'part_id' => $this->shot->id])->assertSessionHasNoErrors();
        expect($sub->fresh())->field_values->toBe([$duration => 120])->group_name->toBe('SC02');

        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'SH010', 'status' => 'active', 'part_id' => $this->shot->id, 'group_name' => '', 'values' => [$duration => 96]])->assertSessionHasNoErrors();
        expect($sub->fresh())->field_values->toBe([$duration => 96])->group_name->toBeNull();

        $aset = flexPart('Serial / film animasi', 'Aset');
        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'SH010', 'status' => 'active', 'part_id' => $aset->id])->assertSessionHasNoErrors();
        expect($sub->fresh()->field_values)->toBeNull();
    });
});

describe('changing a field', function () {
    it('keeps the values that still fit a new field type and drops the rest, so sub projects still save', function () {
        $duration = flexField($this->shot, 'Durasi');
        $device = flexField($this->shot, 'Render device');
        $sub = $this->project->subProjects()->create(['name' => 'SH030', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'field_values' => [$duration => 50, $device => 'GARENG']]);
        $type = ProjectType::query()->findOrFail(projectTypeId('Serial / film animasi'));

        $parts = $type->parts()->with(['stages', 'fields'])->get()->map(fn (ProjectTypePart $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'stage_ids' => $p->stageIds(),
            'fields' => $p->id === $this->shot->id
                ? [['id' => $duration, 'label' => 'Durasi', 'type' => 'text'], ['id' => $device, 'label' => 'Render device', 'type' => 'select', 'options' => ['PETRUK']]]
                : $p->fields->map(fn ($f) => ['id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'unit' => $f->unit, 'options' => $f->options])->all(),
        ])->all();
        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), ['name' => $type->name, 'parts' => $parts])->assertSessionHasNoErrors();

        expect($sub->fresh()->field_values)->toBe([$duration => '50']);
        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'SH030', 'status' => 'active', 'part_id' => $this->shot->id, 'values' => $sub->fresh()->field_values])
            ->assertSessionHasNoErrors();
    });
});

describe('optional stages', function () {
    it('marks optional stages among the missing ones of a sub project', function () {
        $sub = $this->project->subProjects()->create(['name' => 'SH020', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'lead_user_id' => $this->lead->id]);

        $this->actingAs($this->lead)->get(route('projects.sub.show', [$this->project, $sub]))
            ->assertInertia(fn ($page) => $page->has('missing_stages', 4)
                ->where('missing_stages.2.name', 'FX')->where('missing_stages.2.optional', true)
                ->where('missing_stages.0.optional', false)
                ->where('sub_project.part.stages.2.optional', true));
    });
});

describe('client approval', function () {
    beforeEach(function () {
        $this->pre = flexPart('Serial / film animasi', 'Pra-produksi');
        $this->sub = $this->project->subProjects()->create(['name' => 'Pra-produksi', 'status' => ProjectStatus::Active, 'part_id' => $this->pre->id, 'lead_user_id' => $this->lead->id]);
    });

    $finish = function (Task $task, $test) {
        TaskAssignee::query()->firstOrCreate(['task_id' => $task->id, 'user_id' => $test->member->id], ['part_status' => PartStatus::Open, 'assigned_at' => now()]);
        $task->forceFill(['status' => TaskStatus::InProgress])->save();
        $test->actingAs($test->member)->post(route('tasks.submit', $task), ['note' => 'Storyboard verse 1 selesai', 'evidence_url' => 'https://drive.google.com/file/d/x'])->assertSessionHasNoErrors();
        $submission = $task->submissions()->latest('id')->firstOrFail();
        $test->actingAs($test->lead)->post(route('tasks.review', $task), ['decision' => 'approve', 'submission_id' => $submission->id])->assertSessionHasNoErrors();

        return $task->fresh();
    };

    it('flags stage tasks and new tasks of a client stage, and lets the lead choose', function () {
        $this->actingAs($this->lead)->post(route('projects.sub.stages', [$this->project, $this->sub]), ['steps' => [['stage_id' => flexStage('Storyboard')], ['stage_id' => flexStage('Standar produksi')]]])
            ->assertSessionHasNoErrors();
        $tasks = Task::query()->where('sub_project_id', $this->sub->id)->get()->keyBy(fn (Task $t) => $t->stage->name);
        expect($tasks['Storyboard']->client_review)->toBeTrue()
            ->and($tasks['Standar produksi']->client_review)->toBeFalse();

        $store = fn (array $data) => $this->actingAs($this->lead)->post(route('projects.tasks.store', [$this->project, $this->sub]), ['title' => 'Naskah revisi', 'priority' => 'normal', ...$data]);
        $store(['stage_id' => flexStage('Naskah')])->assertSessionHasNoErrors();
        $store(['stage_id' => flexStage('Naskah'), 'title' => 'Naskah internal', 'client_review' => false])->assertSessionHasNoErrors();
        expect(Task::query()->where('title', 'Naskah revisi')->value('client_review'))->toBeTrue()
            ->and(Task::query()->where('title', 'Naskah internal')->value('client_review'))->toBeFalse();
    });

    it('waits for the client after the lead approves, and records approval', function () use ($finish) {
        $task = Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $this->sub->id, 'stage_id' => flexStage('Storyboard'), 'title' => 'Storyboard EPS 002', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id, 'client_review' => true]);
        $task = $finish($task, $this);

        expect($task->status)->toBe(TaskStatus::Done)->and($task->awaitsClient())->toBeTrue();
        $this->actingAs($this->lead)->get(route('projects.show', $this->project))
            ->assertInertia(fn ($page) => $page->where('summary.client_waiting', 1)->where('tasks.0.client', 'waiting'));

        $this->actingAs($this->member)->post(route('tasks.client', $task), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'approved', 'note' => 'OK dari klien'])->assertSessionHasNoErrors();

        $task->refresh();
        expect($task->client_approved_by)->toBe($this->lead->id)
            ->and($task->client_note)->toBe('OK dari klien')
            ->and($task->awaitsClient())->toBeFalse()
            ->and(AuditLog::query()->where('action', 'task.client_approved')->exists())->toBeTrue();

        // Once approved there is nothing left to decide
        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'changes', 'note' => 'Ulang'])->assertForbidden();
    });

    it('sends client changes back to the people on the task, and waits for the client again after the lead', function () use ($finish) {
        $task = Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $this->sub->id, 'stage_id' => flexStage('Animatic'), 'title' => 'Animatic EPS 002', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id, 'client_review' => true]);
        $task = $finish($task, $this);

        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'changes'])->assertSessionHasErrors('note');
        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'changes', 'note' => 'Kap lampu diganti weaving'])->assertSessionHasNoErrors();

        $task->refresh();
        expect($task->status)->toBe(TaskStatus::ChangesRequested)
            ->and($task->client_note)->toBe('Kap lampu diganti weaving')
            ->and(TaskAssignee::query()->where('task_id', $task->id)->value('part_status'))->toBe(PartStatus::ChangesRequested)
            ->and(AuditLog::query()->where('action', 'task.client_changes')->exists())->toBeTrue();

        $task = $finish($task, $this);
        expect($task->status)->toBe(TaskStatus::Done)->and($task->awaitsClient())->toBeTrue();
    });

    it('clears the client approval when finished work runs again', function () use ($finish) {
        $task = Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $this->sub->id, 'stage_id' => flexStage('Scoring'), 'title' => 'Scoring EPS 002', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id, 'client_review' => true]);
        $task = $finish($task, $this);
        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'approved'])->assertSessionHasNoErrors();

        // A new person on the task opens it again
        $other = userWithRole(Role::Employee);
        ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $other->id, 'assigned_at' => now()]);
        $this->actingAs($this->lead)->put(route('tasks.update', $task), ['title' => $task->title, 'priority' => 'normal', 'assignee_ids' => [$this->member->id, $other->id]])->assertSessionHasNoErrors();

        expect($task->fresh())->status->not->toBe(TaskStatus::Done)->client_approved_at->toBeNull();
    });

    it('drops the approval note when the work runs again, so it does not read as a revision request', function () use ($finish) {
        $task = Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $this->sub->id, 'stage_id' => flexStage('Naskah'), 'title' => 'Naskah EPS 002', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id, 'client_review' => true]);
        $task = $finish($task, $this);
        $this->actingAs($this->lead)->post(route('tasks.client', $task), ['decision' => 'approved', 'note' => 'Oke'])->assertSessionHasNoErrors();

        $other = userWithRole(Role::Employee);
        ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $other->id, 'assigned_at' => now()]);
        $this->actingAs($this->lead)->put(route('tasks.update', $task), ['title' => $task->title, 'priority' => 'normal', 'assignee_ids' => [$this->member->id, $other->id]])->assertSessionHasNoErrors();

        expect($task->fresh()->client_note)->toBeNull();
    });
});

describe('programs', function () {
    it('makes a program from the project form, reuses one by name, and keeps it on an edit without the field', function () {
        $this->actingAs($this->lead)->post(route('projects.store'), ['name' => 'DOWIE EPS 003', 'status' => 'active', 'project_type_id' => projectTypeId('Serial / film animasi'), 'new_program' => 'DOWIE'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('projects.store'), ['name' => 'DOWIE EPS 004', 'status' => 'active', 'project_type_id' => projectTypeId('Serial / film animasi'), 'new_program' => 'dowie'])
            ->assertSessionHasNoErrors();

        $program = Program::query()->sole();
        $eps3 = Project::query()->where('name', 'DOWIE EPS 003')->firstOrFail();
        expect($program->name)->toBe('DOWIE')
            ->and(Project::query()->where('program_id', $program->id)->count())->toBe(2)
            ->and(AuditLog::query()->where('action', 'program.created')->count())->toBe(1);

        $this->actingAs($this->lead)->put(route('projects.update', $eps3), ['name' => 'DOWIE EPS 003', 'status' => 'active'])->assertSessionHasNoErrors();
        expect($eps3->fresh()->program_id)->toBe($program->id);

        $this->actingAs($this->lead)->put(route('projects.update', $eps3), ['name' => 'DOWIE EPS 003', 'status' => 'active', 'program_id' => null])->assertSessionHasNoErrors();
        expect($eps3->fresh()->program_id)->toBeNull();

        $this->actingAs($this->lead)->get(route('projects.index'))
            ->assertInertia(fn ($page) => $page->has('programs', 1)->where('programs.0.name', 'DOWIE'));
    });

    it('lets managers rename a program and delete it only when no project is in it', function () {
        $program = Program::query()->create(['name' => 'Klien Kopi']);
        $this->project->update(['program_id' => $program->id]);

        $this->actingAs($this->member)->put(route('projects.programs.update', $program), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->lead)->put(route('projects.programs.update', $program), ['name' => 'Klien Kopi Nusantara', 'description' => 'Retainer 2026'])->assertSessionHasNoErrors();
        expect($program->fresh()->name)->toBe('Klien Kopi Nusantara');

        $this->actingAs($this->lead)->delete(route('projects.programs.destroy', $program))->assertSessionHasErrors('program');
        $this->project->delete();
        $this->actingAs($this->lead)->delete(route('projects.programs.destroy', $program))->assertSessionHasErrors('program');

        $this->project->forceDelete();
        $this->actingAs($this->lead)->delete(route('projects.programs.destroy', $program))->assertSessionHasNoErrors();
        expect(Program::query()->whereKey($program->id)->exists())->toBeFalse();
    });
});
