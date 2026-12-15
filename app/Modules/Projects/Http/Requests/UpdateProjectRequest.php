<?php

namespace App\Modules\Projects\Http\Requests;

use App\Modules\Identity\Access\Permission;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Http\Controllers\ProgramController;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Services\HourBudget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageProjects);
    }

    public function rules(): array
    {
        $id = $this->route('project')->getKey();

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('projects', 'code')->ignore($id)],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'budget_hours' => HourBudget::rules($this->user()),
            ...ProgramController::rules(),
            'project_type_id' => ['sometimes', 'nullable', 'integer', Rule::exists('project_types', 'id')],
        ];
    }

    /**
     * A new type must be switched on. Once a sub project has a kind from the current type, the type stays: the
     * kinds and their stages belong to it (docs/18).
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('project_type_id') || ! $this->has('project_type_id')) {
                return;
            }

            /** @var Project $project */
            $project = $this->route('project');
            $typeId = $this->filled('project_type_id') ? (int) $this->input('project_type_id') : null;

            if ($typeId === $project->project_type_id) {
                return;
            }

            if (SubProject::query()->withTrashed()->where('project_id', $project->id)->whereNotNull('part_id')->exists()) {
                $validator->errors()->add('project_type_id', __('projects::messages.type_locked'));

                return;
            }

            if ($typeId === null && ProjectType::query()->where('is_active', true)->exists()) {
                $validator->errors()->add('project_type_id', __('projects::messages.type_required'));

                return;
            }

            if ($typeId !== null && ! ProjectType::query()->whereKey($typeId)->where('is_active', true)->exists()) {
                $validator->errors()->add('project_type_id', __('projects::messages.type_inactive'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            ...HourBudget::messages(),
            'name.required' => __('projects::messages.name_required'),
            'code.unique' => __('projects::messages.code_taken'),
        ];
    }
}
