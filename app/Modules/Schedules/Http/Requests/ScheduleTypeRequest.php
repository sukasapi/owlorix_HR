<?php

namespace App\Modules\Schedules\Http\Requests;

use App\Modules\Identity\Access\Permission;
use App\Modules\Schedules\Models\ScheduleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or edit a kind of jadwal: its name, whether it has a time of day, whether it may span days, and on or off. */
class ScheduleTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageSettings);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    public function rules(): array
    {
        /** @var ScheduleType|null $type */
        $type = $this->route('type');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('schedule_types', 'name')->ignore($type?->id)],
            'uses_time' => ['required', 'boolean'],
            'multi_day' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('schedules::messages.type_name_required'),
            'name.unique' => __('schedules::messages.type_name_taken'),
        ];
    }
}
