<?php

namespace App\Modules\Projects\Http\Requests;

use App\Modules\Projects\Enums\TaskPriority;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Task fields. Assignees and "evidence required" are applied only when a lead saves (the controller decides); a
 * form without `assignee_ids` keeps the assignees. The pipeline stage can be set by anyone who may save the task,
 * a proposer included.
 */
class TaskRequest extends FormRequest
{
    /** Most people on one task (docs/15 section 3) */
    public const MAX_ASSIGNEES = 20;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            ...self::assigneeRules(),
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0.25', 'max:999'],
            'evidence_required' => ['sometimes', 'boolean'],
            'client_review' => ['sometimes', 'boolean'],
            'stage_id' => ['nullable', 'integer', Rule::exists('pipeline_stages', 'id')],
        ];
    }

    /**
     * New stage values must be active; a task may keep a stage that was switched off after it was set. In a sub
     * project whose kind has stages (docs/18) the stage is required and must be one of the kind's; an edit without
     * the field keeps the stage.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('stage_id')) {
                return;
            }

            $stageId = $this->input('stage_id');
            /** @var Task|null $task */
            $task = $this->route('task');
            $keeps = $task !== null && ! blank($stageId) && (int) $task->stage_id === (int) $stageId;

            /** @var SubProject|null $subProject */
            $subProject = $this->route('subProject') ?? $task?->subProject;
            $allowed = $subProject?->allowedStageIds();

            if ($allowed !== null && ($task === null || $this->has('stage_id'))) {
                if (blank($stageId)) {
                    $validator->errors()->add('stage_id', __('projects::messages.stage_required'));

                    return;
                }

                if (! $keeps && ! in_array((int) $stageId, $allowed, true)) {
                    $validator->errors()->add('stage_id', __('projects::messages.stage_not_in_part', ['part' => $subProject->part->name]));

                    return;
                }
            }

            if (blank($stageId) || $keeps) {
                return;
            }

            if (! PipelineStage::query()->whereKey($stageId)->where('is_active', true)->exists()) {
                $validator->errors()->add('stage_id', __('projects::messages.stage_inactive'));
            }
        }];
    }

    /**
     * `assignee_ids`: active people, each once, at most MAX_ASSIGNEES. Shared with the decision on a proposal.
     *
     * @return array<string, list<mixed>>
     */
    public static function assigneeRules(): array
    {
        return [
            'assignee_ids' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_ASSIGNEES],
            'assignee_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('status', 'active')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public static function assigneeMessages(): array
    {
        return [
            'assignee_ids.max' => __('projects::messages.assignees_max', ['max' => self::MAX_ASSIGNEES]),
            'assignee_ids.*.exists' => __('projects::messages.assignee_inactive'),
            'assignee_ids.*.distinct' => __('projects::messages.assignee_inactive'),
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => __('projects::messages.task_title_required'),
            'title.min' => __('projects::messages.task_title_required'),
            ...self::assigneeMessages(),
        ];
    }
}
