<?php

namespace App\Modules\Projects\Http\Requests;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Services\StageTasks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * `steps`: stages to make a task for, each with an optional assignee who must be an active project member. Used when
 * a lead adds the missing stages of a sub project, and by SubProjectRequest when a sub project is created.
 */
class StageStepsRequest extends FormRequest
{
    /** Checked before validation, so someone who may not add tasks here learns nothing from the error messages. */
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::forUser($this->user())->allows('createTask', $this->route('subProject'));
    }

    public function rules(): array
    {
        return self::stepRules(required: true);
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var SubProject $subProject */
            $subProject = $this->route('subProject');
            $missing = app(StageTasks::class)->missing($subProject)->pluck('id')->map(fn ($id) => (int) $id)->all();

            self::checkSteps($validator, $this->input('steps', []), $missing, $subProject->project_id);
        }];
    }

    public function messages(): array
    {
        return self::stepMessages();
    }

    /** @return array<string, list<mixed>> */
    public static function stepRules(bool $required): array
    {
        return [
            'steps' => [$required ? 'required' : 'sometimes', 'array', ...($required ? ['min:1'] : []), 'max:60'],
            'steps.*.stage_id' => ['required', 'integer', 'distinct'],
            'steps.*.assignee_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public static function stepMessages(): array
    {
        return [
            'steps.required' => __('projects::messages.steps_required'),
            'steps.min' => __('projects::messages.steps_required'),
        ];
    }

    /**
     * Each stage must be one of $allowed; each assignee an active member of the project.
     *
     * @param  array<int, mixed>  $steps
     * @param  list<int>  $allowed
     */
    public static function checkSteps(Validator $validator, array $steps, array $allowed, int $projectId): void
    {
        $assignees = collect($steps)->pluck('assignee_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $members = $assignees->isEmpty() ? collect() : User::query()
            ->whereIn('id', $assignees)
            ->where('status', UserStatus::Active)
            ->whereIn('id', ProjectMember::query()->select('user_id')->where('project_id', $projectId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        foreach ($steps as $i => $step) {
            if (! in_array((int) ($step['stage_id'] ?? 0), $allowed, true)) {
                $validator->errors()->add("steps.{$i}.stage_id", __('projects::messages.step_stage_invalid'));
            }

            $assignee = $step['assignee_id'] ?? null;

            if ($assignee !== null && ! $members->contains((int) $assignee)) {
                $validator->errors()->add("steps.{$i}.assignee_id", __('projects::messages.step_assignee_invalid'));
            }
        }
    }
}
