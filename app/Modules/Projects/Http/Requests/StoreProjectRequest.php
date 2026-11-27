<?php

namespace App\Modules\Projects\Http\Requests;

use App\Modules\Identity\Access\Permission;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Http\Controllers\ProgramController;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Services\HourBudget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageProjects);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('projects', 'code')],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'budget_hours' => HourBudget::rules($this->user()),
            ...ProgramController::rules(),
            // Every new project picks a type while any is switched on (docs/18), so projects are built the same way
            'project_type_id' => [
                ProjectType::query()->where('is_active', true)->exists() ? 'required' : 'nullable',
                'integer',
                Rule::exists('project_types', 'id')->where('is_active', true),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            ...HourBudget::messages(),
            'name.required' => __('projects::messages.name_required'),
            'code.unique' => __('projects::messages.code_taken'),
            'project_type_id.required' => __('projects::messages.type_required'),
            'project_type_id.exists' => __('projects::messages.type_inactive'),
        ];
    }
}
