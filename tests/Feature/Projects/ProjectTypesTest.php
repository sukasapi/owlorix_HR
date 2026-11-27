<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Shared\Audit\AuditLog;

// docs/18: project types, kinds of sub project with their stages, stage tasks made at once, stage required on tasks.

function stageId(string $name): int
{
    return (int) PipelineStage::query()->where('name', $name)->value('id');
}

function typePart(string $type, string $part): ProjectTypePart
{
    return ProjectTypePart::query()->with('stages')
        ->where('project_type_id', projectTypeId($type))
        ->where('name', $part)
        ->firstOrFail();
}

beforeEach(function () {
    $this->lead = userWithRole(Role::TeamLead);
    $this->member = userWithRole(Role::Employee);
    $this->outsider = userWithRole(Role::Employee);

    $this->project = Project::query()->create([
        'name' => 'Iklan Kopi', 'code' => 'IK', 'status' => ProjectStatus::Active,
        'project_type_id' => projectTypeId('Iklan / komersial'),
    ]);
    ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $this->member->id, 'assigned_at' => now()]);
    $this->shot = typePart('Iklan / komersial', 'Shot');
});

describe('seeded types', function () {
    it('seeds four types with their kinds and stages in pipeline order', function () {
        expect(ProjectType::query()->ordered()->pluck('name')->all())->toBe(['Serial / film animasi', 'Iklan / komersial', 'Desain grafis / web', 'Internal'])
            ->and($this->shot->stages->pluck('name')->all())->toBe(['Layout', 'Animasi', 'FX', 'LRC'])
            ->and(typePart('Desain grafis / web', 'Desain')->stages->pluck('name')->all())->toBe(['Brief', 'Konsep', 'Desain', 'Revisi', 'File final'])
            ->and(typePart('Internal', 'Kegiatan')->stages)->toHaveCount(0);
    });
});

describe('Jenis proyek admin', function () {
    it('is open to Team Leads and up, and refuses employees', function () {
        $this->actingAs($this->member)->get(route('admin.project-types.index'))->assertForbidden();
        $this->actingAs($this->member)->post(route('admin.project-types.store'), ['name' => 'X', 'parts' => [['name' => 'A', 'stage_ids' => []]]])->assertForbidden();

        foreach ([Role::TeamLead, Role::ProjectManager, Role::ProjectDirector, Role::Superadmin] as $role) {
            $this->actingAs(userWithRole($role))->get(route('admin.project-types.index'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->component('admin/project-types/Index')->has('types', 4)->has('stages', 30));
        }
    });

    it('adds a type with its kinds and stages, with audit', function () {
        $this->actingAs($this->lead)->post(route('admin.project-types.store'), [
            'name' => 'Motion graphic',
            'description' => 'Video pendek 2D.',
            'parts' => [
                ['name' => 'Video', 'stage_ids' => [stageId('Render'), stageId('Storyboard'), stageId('Animasi')]],
                ['name' => 'Aset', 'stage_ids' => []],
            ],
        ])->assertSessionHasNoErrors();

        $type = ProjectType::query()->where('name', 'Motion graphic')->firstOrFail();
        $parts = $type->parts()->with('stages')->get();

        // Stages read back in pipeline order whatever order the form sent
        expect($parts->pluck('name')->all())->toBe(['Video', 'Aset'])
            ->and($parts[0]->stages->pluck('name')->all())->toBe(['Storyboard', 'Animasi', 'Render'])
            ->and($type->created_by)->toBe($this->lead->id)
            ->and(AuditLog::query()->where('action', 'project_type.created')->firstOrFail()->after['parts'][0]['name'])->toBe('Video');
    });

    it('refuses a duplicate name, an empty kind list, twin kind names, and a switched-off stage', function () {
        $fx = PipelineStage::query()->where('name', 'FX')->firstOrFail();
        $fx->update(['is_active' => false]);

        $post = fn (array $data) => $this->actingAs($this->lead)->post(route('admin.project-types.store'), $data);

        $post(['name' => 'Internal', 'parts' => [['name' => 'A', 'stage_ids' => []]]])->assertSessionHasErrors('name');
        $post(['name' => 'Baru', 'parts' => []])->assertSessionHasErrors('parts');
        $post(['name' => 'Baru', 'parts' => [['name' => 'Shot', 'stage_ids' => []], ['name' => 'shot', 'stage_ids' => []]]])->assertSessionHasErrors('parts.1.name');
        $post(['name' => 'Baru', 'parts' => [['name' => 'Shot', 'stage_ids' => [$fx->id]]]])->assertSessionHasErrors('parts.0.stage_ids');
    });

    it('renames, reorders, and edits kinds while keeping their ids, and keeps a switched-off stage already on a kind', function () {
        $type = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));
        $parts = $type->parts()->with('stages')->get();
        PipelineStage::query()->whereKey(stageId('FX'))->update(['is_active' => false]);

        // Swap the first two names, and keep FX on Shot although it is switched off now
        $payload = $parts->map(fn (ProjectTypePart $part) => ['id' => $part->id, 'name' => $part->name, 'stage_ids' => $part->stageIds()])->all();
        [$payload[0]['name'], $payload[1]['name']] = [$payload[1]['name'], $payload[0]['name']];
        $payload = array_reverse($payload);

        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), ['name' => 'Iklan', 'parts' => $payload, 'is_active' => true])
            ->assertSessionHasNoErrors();

        $after = $type->fresh()->parts()->with('stages')->get();
        expect($type->fresh()->name)->toBe('Iklan')
            ->and($after->pluck('id')->all())->toBe(array_column($payload, 'id'))
            ->and($after->firstWhere('id', $this->shot->id)->stages->pluck('name'))->toContain('FX')
            ->and(AuditLog::query()->where('action', 'project_type.updated')->exists())->toBeTrue();
    });

    it('refuses to drop a kind a sub project uses, and a kind id from another type', function () {
        $this->project->subProjects()->create(['name' => 'Shot 010', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id]);
        $type = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));

        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), [
            'name' => $type->name,
            'parts' => [['name' => 'Aset', 'stage_ids' => []]],
        ])->assertSessionHasErrors('parts');
        expect(ProjectTypePart::query()->whereKey($this->shot->id)->exists())->toBeTrue();

        $foreign = typePart('Internal', 'Kegiatan');
        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), [
            'name' => $type->name,
            'parts' => [['id' => $foreign->id, 'name' => 'Kegiatan', 'stage_ids' => []], ['id' => $this->shot->id, 'name' => 'Shot', 'stage_ids' => []]],
        ])->assertSessionHasErrors('parts.0.id');
        expect($foreign->fresh()->project_type_id)->toBe(projectTypeId('Internal'));
    });

    it('deletes only a type no project uses', function () {
        $used = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));
        $this->actingAs($this->lead)->delete(route('admin.project-types.destroy', $used))->assertSessionHasErrors('type');

        $free = ProjectType::query()->findOrFail(projectTypeId('Internal'));
        $this->actingAs($this->lead)->delete(route('admin.project-types.destroy', $free))->assertSessionHasNoErrors();
        expect(ProjectType::query()->whereKey($free->id)->exists())->toBeFalse()
            ->and(AuditLog::query()->where('action', 'project_type.deleted')->exists())->toBeTrue();
    });
});

describe('projects with a type', function () {
    it('requires an active type for a new project', function () {
        $payload = ['name' => 'Baru', 'status' => 'active'];
        $this->actingAs($this->lead)->post(route('projects.store'), $payload)->assertSessionHasErrors('project_type_id');

        ProjectType::query()->whereKey(projectTypeId('Internal'))->update(['is_active' => false]);
        $this->actingAs($this->lead)->post(route('projects.store'), [...$payload, 'project_type_id' => projectTypeId('Internal')])->assertSessionHasErrors('project_type_id');

        $this->actingAs($this->lead)->post(route('projects.store'), [...$payload, 'project_type_id' => projectTypeId('Iklan / komersial')])->assertSessionHasNoErrors();
        expect(Project::query()->where('name', 'Baru')->value('project_type_id'))->toBe(projectTypeId('Iklan / komersial'));
    });

    it('lets the type change until a sub project uses one of its kinds', function () {
        $update = fn (int $typeId) => $this->actingAs($this->lead)->put(route('projects.update', $this->project), [
            'name' => $this->project->name, 'code' => 'IK', 'status' => 'active', 'project_type_id' => $typeId,
        ]);

        $update(projectTypeId('Serial / film animasi'))->assertSessionHasNoErrors();
        expect($this->project->fresh()->project_type_id)->toBe(projectTypeId('Serial / film animasi'));

        $this->project->subProjects()->create(['name' => 'Episode 1', 'status' => ProjectStatus::Active, 'part_id' => typePart('Serial / film animasi', 'Shot')->id]);
        $update(projectTypeId('Internal'))->assertSessionHasErrors('project_type_id');

        // A form without the field keeps the type
        $this->actingAs($this->lead)->put(route('projects.update', $this->project), ['name' => 'Iklan Kopi 2', 'code' => 'IK', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        expect($this->project->fresh()->project_type_id)->toBe(projectTypeId('Serial / film animasi'));
    });
});

describe('sub projects with stage tasks', function () {
    it('makes several sub projects at once, each with a task per ticked stage', function () {
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [
            'names' => ['Shot 010', 'Shot 020'],
            'part_id' => $this->shot->id,
            'status' => 'active',
            'due_date' => '2026-12-10',
            'lead_user_id' => $this->lead->id,
            'steps' => [
                ['stage_id' => stageId('LRC'), 'assignee_id' => null],
                ['stage_id' => stageId('Animasi'), 'assignee_id' => $this->member->id],
            ],
        ])->assertRedirect(route('projects.show', [$this->project, 'bagian' => 'subs']));

        $subs = SubProject::query()->where('project_id', $this->project->id)->orderBy('id')->get();
        expect($subs->pluck('name')->all())->toBe(['Shot 010', 'Shot 020'])
            ->and($subs->pluck('part_id')->unique()->all())->toBe([$this->shot->id]);

        $tasks = Task::query()->with('assignees')->where('sub_project_id', $subs[0]->id)->orderBy('position')->get();
        // Pipeline order, not form order; named after stage and sub project; todo with the sub project's due date
        expect($tasks->pluck('title')->all())->toBe(['Animasi Shot 010', 'LRC Shot 010'])
            ->and($tasks->pluck('position')->all())->toBe([1, 2])
            ->and($tasks[0]->status)->toBe(TaskStatus::Todo)
            ->and($tasks[0]->due_date->format('Y-m-d'))->toBe('2026-12-10')
            ->and($tasks[0]->assignees->pluck('id')->all())->toBe([$this->member->id])
            ->and($tasks[1]->assignees)->toHaveCount(0)
            ->and(Task::query()->where('project_id', $this->project->id)->count())->toBe(4)
            ->and(AuditLog::query()->where('action', 'task.created')->where('after->source', 'stage_steps')->count())->toBe(4);
    });

    it('opens the one sub project made and needs a kind from the project type', function () {
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['name' => 'Shot 030', 'status' => 'active'])
            ->assertSessionHasErrors('part_id');
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['name' => 'Shot 030', 'status' => 'active', 'part_id' => typePart('Internal', 'Kegiatan')->id])
            ->assertSessionHasErrors('part_id');

        $response = $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['name' => 'Shot 030', 'status' => 'active', 'part_id' => $this->shot->id]);
        $sub = SubProject::query()->where('name', 'Shot 030')->firstOrFail();
        $response->assertRedirect(route('projects.sub.show', [$this->project, $sub]));
    });

    it('refuses a stage outside the kind, an assignee from outside the project, and twin names', function () {
        $base = ['names' => ['Shot 040'], 'status' => 'active', 'part_id' => $this->shot->id];

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [...$base, 'steps' => [['stage_id' => stageId('Rigging')]]])
            ->assertSessionHasErrors('steps.0.stage_id');
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [...$base, 'steps' => [['stage_id' => stageId('Layout'), 'assignee_id' => $this->outsider->id]]])
            ->assertSessionHasErrors('steps.0.assignee_id');
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), [...$base, 'names' => ['Shot 040', 'shot 040']])
            ->assertSessionHasErrors('names.1');
        expect(SubProject::query()->where('name', 'Shot 040')->exists())->toBeFalse();
    });

    it('lets the lead add the missing stages later, and only those', function () {
        $sub = $this->project->subProjects()->create(['name' => 'Shot 050', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'lead_user_id' => $this->lead->id]);
        Task::query()->create([
            'project_id' => $this->project->id, 'sub_project_id' => $sub->id, 'stage_id' => stageId('Layout'),
            'title' => 'Layout Shot 050', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id, 'position' => 1,
        ]);

        $this->actingAs($this->lead)->get(route('projects.sub.show', [$this->project, $sub]))
            ->assertInertia(fn ($page) => $page->has('missing_stages', 3)->where('missing_stages.0.name', 'Animasi')->where('sub_project.part.name', 'Shot'));

        $this->actingAs($this->lead)->post(route('projects.sub.stages', [$this->project, $sub]), ['steps' => [['stage_id' => stageId('Layout')]]])
            ->assertSessionHasErrors('steps.0.stage_id');
        $this->actingAs($this->member)->post(route('projects.sub.stages', [$this->project, $sub]), ['steps' => [['stage_id' => stageId('FX')]]])
            ->assertForbidden();

        $this->actingAs($this->lead)->post(route('projects.sub.stages', [$this->project, $sub]), ['steps' => [['stage_id' => stageId('FX')], ['stage_id' => stageId('Animasi')]]])
            ->assertSessionHasNoErrors();
        expect(Task::query()->where('sub_project_id', $sub->id)->orderBy('position')->pluck('title')->all())->toBe(['Layout Shot 050', 'Animasi Shot 050', 'FX Shot 050']);
    });

    it('fixes the kind of a sub project once it has tasks', function () {
        $sub = $this->project->subProjects()->create(['name' => 'Aset Nara', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id]);
        $aset = typePart('Iklan / komersial', 'Aset');

        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'Aset Nara', 'status' => 'active', 'part_id' => $aset->id])
            ->assertSessionHasNoErrors();
        expect($sub->fresh()->part_id)->toBe($aset->id);

        Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $sub->id, 'stage_id' => stageId('Rigging'), 'title' => 'Rig', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id]);
        $this->actingAs($this->lead)->put(route('projects.sub.update', [$this->project, $sub]), ['name' => 'Aset Nara', 'status' => 'active', 'part_id' => $this->shot->id])
            ->assertSessionHasErrors('part_id');
    });
});

describe('review findings', function () {
    it('makes no stage tasks in a done project or for a sub project created as done', function () {
        $steps = ['steps' => [['stage_id' => stageId('Layout')]]];

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['names' => ['Shot 070'], 'status' => 'done', 'part_id' => $this->shot->id, ...$steps])
            ->assertSessionHasErrors('steps');

        $this->project->update(['status' => ProjectStatus::Done]);
        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['names' => ['Shot 071'], 'status' => 'active', 'part_id' => $this->shot->id, ...$steps])
            ->assertSessionHasErrors('steps');

        expect(Task::query()->where('project_id', $this->project->id)->count())->toBe(0);
    });

    it('makes no task for a stage that was switched off, though it stays on the kind', function () {
        PipelineStage::query()->whereKey(stageId('FX'))->update(['is_active' => false]);
        $sub = $this->project->subProjects()->create(['name' => 'Shot 080', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'lead_user_id' => $this->lead->id]);

        $this->actingAs($this->lead)->post(route('projects.sub.store', $this->project), ['names' => ['Shot 081'], 'status' => 'active', 'part_id' => $this->shot->id, 'steps' => [['stage_id' => stageId('FX')]]])
            ->assertSessionHasErrors('steps.0.stage_id');
        $this->actingAs($this->lead)->post(route('projects.sub.stages', [$this->project, $sub]), ['steps' => [['stage_id' => stageId('FX')]]])
            ->assertSessionHasErrors('steps.0.stage_id');
        $this->actingAs($this->lead)->get(route('projects.sub.show', [$this->project, $sub]))
            ->assertInertia(fn ($page) => $page->has('missing_stages', 3)->where('missing_stages', fn ($stages) => ! collect($stages)->pluck('name')->contains('FX')));
    });

    it('refuses the same kind id twice and a kind name with control characters', function () {
        $type = ProjectType::query()->findOrFail(projectTypeId('Iklan / komersial'));

        $this->actingAs($this->lead)->put(route('admin.project-types.update', $type), [
            'name' => $type->name,
            'parts' => [['id' => $this->shot->id, 'name' => 'A', 'stage_ids' => []], ['id' => $this->shot->id, 'name' => 'B', 'stage_ids' => []]],
        ])->assertSessionHasErrors('parts.1.id');
        $this->actingAs($this->lead)->post(route('admin.project-types.store'), ['name' => 'Baru', 'parts' => [['name' => "\x01".'5', 'stage_ids' => []]]])
            ->assertSessionHasErrors('parts.0.name');
        $this->actingAs($this->lead)->post(route('admin.project-types.store'), ['name' => 'Baru', 'parts' => [['name' => 'Shot', 'stage_ids' => [999999]]]])
            ->assertSessionHasErrors('parts.0.stage_ids');
    });

    it('keeps a type on a typed project while any type is switched on', function () {
        $this->actingAs($this->lead)->put(route('projects.update', $this->project), ['name' => 'Iklan Kopi', 'code' => 'IK', 'status' => 'active', 'project_type_id' => null])
            ->assertSessionHasErrors('project_type_id');
        expect($this->project->fresh()->project_type_id)->toBe(projectTypeId('Iklan / komersial'));
    });
});

describe('stage on tasks of a typed sub project', function () {
    beforeEach(function () {
        $this->sub = $this->project->subProjects()->create(['name' => 'Shot 060', 'status' => ProjectStatus::Active, 'part_id' => $this->shot->id, 'lead_user_id' => $this->lead->id]);
    });

    it('requires one of the kind stages when a task is added or proposed', function () {
        $store = fn ($user, array $data) => $this->actingAs($user)->post(route('projects.tasks.store', [$this->project, $this->sub]), ['title' => 'Blocking', 'priority' => 'normal', ...$data]);

        $store($this->lead, [])->assertSessionHasErrors('stage_id');
        $store($this->member, ['stage_id' => null])->assertSessionHasErrors('stage_id');
        $store($this->lead, ['stage_id' => stageId('Rigging')])->assertSessionHasErrors('stage_id');
        $store($this->member, ['stage_id' => stageId('Animasi')])->assertSessionHasNoErrors();

        expect(Task::query()->where('sub_project_id', $this->sub->id)->value('stage_id'))->toBe(stageId('Animasi'));
    });

    it('keeps the stage on an edit without the field, and refuses clearing it', function () {
        $task = Task::query()->create(['project_id' => $this->project->id, 'sub_project_id' => $this->sub->id, 'stage_id' => stageId('Layout'), 'title' => 'Layout', 'status' => TaskStatus::Todo, 'priority' => 'normal', 'created_by' => $this->lead->id]);

        $this->actingAs($this->lead)->put(route('tasks.update', $task), ['title' => 'Layout 2', 'priority' => 'normal'])->assertSessionHasNoErrors();
        expect($task->fresh()->stage_id)->toBe(stageId('Layout'));

        $this->actingAs($this->lead)->put(route('tasks.update', $task), ['title' => 'Layout 2', 'priority' => 'normal', 'stage_id' => null])->assertSessionHasErrors('stage_id');
        $this->actingAs($this->lead)->put(route('tasks.update', $task), ['title' => 'Layout 2', 'priority' => 'normal', 'stage_id' => stageId('LRC')])->assertSessionHasNoErrors();
        expect($task->fresh()->stage_id)->toBe(stageId('LRC'));
    });

    it('leaves untyped sub projects free, as before', function () {
        $free = $this->project->subProjects()->create(['name' => 'Lain-lain', 'status' => ProjectStatus::Active, 'lead_user_id' => $this->lead->id]);
        $this->actingAs($this->lead)->post(route('projects.tasks.store', [$this->project, $free]), ['title' => 'Rapat klien', 'priority' => 'normal'])
            ->assertSessionHasNoErrors();
    });
});
