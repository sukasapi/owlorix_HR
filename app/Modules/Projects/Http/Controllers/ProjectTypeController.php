<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Access\Permission;
use App\Modules\Projects\Http\Requests\ProjectTypeRequest;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\ProjectTypePartField;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Services\PartFields;
use App\Modules\Projects\Services\TaskPresenter;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jenis proyek (docs/18): what a project of each type is made of. Team Leads and up edit them. A part that sub
 * projects use cannot be removed and a type that projects use cannot be deleted; both can still be renamed, and a
 * type can be switched off so new projects stop picking it.
 */
class ProjectTypeController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage', ProjectType::class);

        $types = ProjectType::query()
            ->with(['parts' => fn ($q) => $q->withCount('subProjects'), 'parts.stages', 'parts.fields'])
            ->withCount(['projects' => fn ($q) => $q->withTrashed()])
            ->ordered()
            ->get()
            ->map(fn (ProjectType $type) => [
                ...TaskPresenter::projectType($type),
                'projects_count' => $type->projects_count,
                'parts' => $type->parts->map(fn (ProjectTypePart $part) => [
                    ...TaskPresenter::typePart($part),
                    'sub_projects_count' => $part->sub_projects_count,
                ])->values(),
            ])
            ->values();

        return Inertia::render('admin/project-types/Index', [
            'types' => $types,
            'stages' => TaskPresenter::stageOptions(),
            'can_pipeline' => $request->user()->hasPermission(Permission::ManagePipeline),
        ]);
    }

    public function store(ProjectTypeRequest $request, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ProjectType::class);

        $data = $request->validated();

        $type = DB::transaction(function () use ($request, $data, $auditor) {
            $type = ProjectType::query()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort' => (int) ProjectType::query()->lockForUpdate()->max('sort') + 1,
                'created_by' => $request->user()->id,
            ]);
            $this->syncParts($type, $data['parts']);
            $auditor->record('project_type.created', $type, null, $this->snapshot($type));

            return $type;
        });

        return back()->with('status', __('projects::messages.type_created', ['name' => $type->name]));
    }

    public function update(ProjectTypeRequest $request, ProjectType $type, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ProjectType::class);

        $data = $request->validated();

        DB::transaction(function () use ($type, $data, $auditor) {
            $before = $this->snapshot($type);
            $type->forceFill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? $type->is_active),
            ])->save();
            $this->syncParts($type, $data['parts']);
            $after = $this->snapshot($type);

            if ($before !== $after) {
                $auditor->record('project_type.updated', $type, $before, $after);
            }
        });

        return back()->with('status', __('projects::messages.type_updated', ['name' => $type->name]));
    }

    /** Only a type no project has used can go; otherwise switch it off. */
    public function destroy(ProjectType $type, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ProjectType::class);

        $used = $type->projects()->withTrashed()->count();

        if ($used > 0) {
            throw ValidationException::withMessages([
                'type' => trans_choice('projects::messages.type_in_use', $used, ['count' => $used, 'name' => $type->name]),
            ]);
        }

        DB::transaction(function () use ($type, $auditor) {
            // A project made with this type in the meantime would otherwise lose its type silently
            ProjectType::query()->whereKey($type->id)->lockForUpdate()->first();
            $used = $type->projects()->withTrashed()->lockForUpdate()->count();

            if ($used > 0) {
                throw ValidationException::withMessages([
                    'type' => trans_choice('projects::messages.type_in_use', $used, ['count' => $used, 'name' => $type->name]),
                ]);
            }

            $auditor->record('project_type.deleted', $type, $this->snapshot($type), null);
            $type->delete();
        });

        return back()->with('status', __('projects::messages.type_deleted', ['name' => $type->name]));
    }

    /**
     * Makes the type's parts match the form: kept ones are renamed, reordered, and given their stages and fields; new
     * ones are added; missing ones are removed, unless a sub project uses them.
     *
     * @param  list<array{id?: int|null, name: string, stage_ids: list<int>, optional_ids?: list<int>, client_ids?: list<int>, fields?: list<array<string, mixed>>}>  $parts
     */
    private function syncParts(ProjectType $type, array $parts): void
    {
        $existing = ProjectTypePart::query()->withCount(['subProjects' => fn ($q) => $q->withTrashed()])
            ->where('project_type_id', $type->id)->lockForUpdate()->get()->keyBy('id');
        $keep = collect($parts)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        // Another admin may have removed a part after this form was validated
        foreach ($keep as $id) {
            if (! $existing->has($id)) {
                throw ValidationException::withMessages(['parts' => __('projects::messages.type_part_unknown')]);
            }
        }

        foreach ($existing as $id => $part) {
            if (in_array($id, $keep, true)) {
                continue;
            }

            if ($part->sub_projects_count > 0) {
                throw ValidationException::withMessages([
                    'parts' => trans_choice('projects::messages.type_part_in_use', $part->sub_projects_count, ['count' => $part->sub_projects_count, 'name' => $part->name]),
                ]);
            }

            $part->delete();
        }

        // Names are unique per type, so a swap of two names needs a free name in between. Real names cannot hold
        // control characters (ProjectTypeRequest), so this placeholder never meets one.
        foreach ($parts as $i => $row) {
            if (! empty($row['id'])) {
                $existing->get((int) $row['id'])->forceFill(['name' => "\x01".$row['id'], 'sort' => $i + 1])->save();
            }
        }

        foreach ($parts as $i => $row) {
            if (! empty($row['id'])) {
                $part = $existing->get((int) $row['id']);
                $part->forceFill(['name' => $row['name'], 'sort' => $i + 1])->save();
            } else {
                $part = $type->parts()->create(['name' => $row['name'], 'sort' => $i + 1]);
            }

            $optional = array_map('intval', $row['optional_ids'] ?? []);
            $client = array_map('intval', $row['client_ids'] ?? []);
            $part->stages()->sync(collect($row['stage_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()
                ->mapWithKeys(fn (int $id) => [$id => ['is_optional' => in_array($id, $optional, true), 'client_review' => in_array($id, $client, true)]])
                ->all());
            $this->syncFields($part, $row['fields'] ?? []);
        }

        $type->unsetRelation('parts');
    }

    /**
     * Kept fields are relabelled and reordered, new ones added, missing ones removed. Values of a removed field stay
     * in `sub_projects.field_values`, unshown and unchecked, until that sub project is saved again.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    private function syncFields(ProjectTypePart $part, array $fields): void
    {
        $existing = ProjectTypePartField::query()->where('part_id', $part->id)->lockForUpdate()->get()->keyBy('id');
        $keep = collect($fields)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        foreach ($keep as $id) {
            if (! $existing->has($id)) {
                throw ValidationException::withMessages(['parts' => __('projects::messages.type_field_unknown')]);
            }
        }

        ProjectTypePartField::query()->where('part_id', $part->id)->whereNotIn('id', $keep)->delete();

        foreach (array_values($fields) as $i => $field) {
            $type = $field['type'];
            $values = [
                'label' => trim($field['label']),
                'type' => $type,
                'unit' => $type === 'number' && filled($field['unit'] ?? null) ? trim($field['unit']) : null,
                'options' => $type === 'select'
                    ? array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $field['options'] ?? []), fn (string $o) => $o !== '')))
                    : null,
                'sort' => $i + 1,
            ];

            if (! empty($field['id'])) {
                $kept = $existing->get((int) $field['id']);
                $changed = $kept->type !== $values['type'] || ($values['type'] === 'select' && $kept->options !== $values['options']);
                $kept->forceFill($values)->save();

                if ($changed) {
                    $this->refitValues($part, $kept);
                }
            } else {
                $part->fields()->create($values);
            }
        }

        $part->unsetRelation('fields');
    }

    /**
     * After a field changes type or choices, each sub project of the kind keeps its value only when it still fits
     * (a number stays as text, "50" stays as a number); otherwise the value goes, so the sub project can be saved again.
     */
    private function refitValues(ProjectTypePart $part, ProjectTypePartField $field): void
    {
        $key = (string) $field->id;

        SubProject::withTrashed()->where('part_id', $part->id)->whereNotNull('field_values')->lockForUpdate()
            ->get()
            ->each(function (SubProject $sub) use ($field, $key) {
                $values = $sub->field_values ?? [];

                if (! array_key_exists($key, $values) && ! array_key_exists($field->id, $values)) {
                    return;
                }

                $fit = PartFields::refit($values[$key] ?? $values[$field->id], $field);
                unset($values[$key], $values[$field->id]);

                if ($fit !== null) {
                    $values[$field->id] = $fit;
                }

                $sub->forceFill(['field_values' => $values === [] ? null : $values])->save();
            });
    }

    /** @return array<string, mixed> */
    private function snapshot(ProjectType $type): array
    {
        $type->load(['parts.stages', 'parts.fields']);

        return [
            'name' => $type->name,
            'description' => $type->description,
            'is_active' => $type->is_active,
            'parts' => $type->parts->map(fn (ProjectTypePart $part) => [
                'name' => $part->name,
                'stage_ids' => $part->stageIds(),
                'optional_ids' => $part->stages->filter(fn ($s) => (bool) $s->pivot->is_optional)->modelKeys(),
                'client_ids' => $part->stages->filter(fn ($s) => (bool) $s->pivot->client_review)->modelKeys(),
                'fields' => $part->fields->map(fn (ProjectTypePartField $f) => [$f->label, $f->type, $f->unit, $f->options])->values()->all(),
            ])->values()->all(),
        ];
    }
}
