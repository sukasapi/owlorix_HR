<?php

namespace App\Modules\Projects\Http\Requests;

use App\Modules\Identity\Access\Permission;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTypePart;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Services\HourBudget;
use App\Modules\Projects\Services\PartFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or edit a sub project. The controller checks that the lead manages projects.
 *
 * Creating takes `items` (one sub project each, at most MAX_NAMES, each with a name and optionally its own field
 * values and description, as pasted from a spreadsheet), `names`, or a single `name`, and `steps`: the stages of the
 * chosen kind to make a task for, each with an optional assignee (docs/18 section 5). In a project with a type the
 * kind (`part_id`) is required and must be one of the type's; in an untyped project there is none. `group_name` puts
 * the new sub projects in one group (a scene), and `values` holds field values shared by all of them; an item's own
 * value wins. Editing takes `name` and `values`.
 */
class SubProjectRequest extends FormRequest
{
    public const MAX_NAMES = 100;

    /** Most stage tasks one request may make (names times ticked stages), so one form cannot stall the server */
    public const MAX_STAGE_TASKS = 500;

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ManageProjects);
    }

    public function rules(): array
    {
        $creating = $this->route('subProject') === null;

        return [
            ...($creating ? [
                'name' => ['required_without_all:names,items', 'nullable', 'string', 'max:120'],
                'names' => ['required_without_all:name,items', 'array', 'min:1', 'max:'.self::MAX_NAMES],
                'names.*' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
                'items' => ['required_without_all:name,names', 'array', 'min:1', 'max:'.self::MAX_NAMES],
                'items.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
                'items.*.description' => ['nullable', 'string', 'max:2000'],
                'items.*.values' => ['nullable', 'array'],
                ...StageStepsRequest::stepRules(required: false),
            ] : [
                'name' => ['required', 'string', 'max:120'],
            ]),
            'part_id' => ['nullable', 'integer'],
            'group_name' => ['nullable', 'string', 'max:60', 'not_regex:/[\x00-\x1F\x7F]/'],
            'values' => ['nullable', 'array'],
            'description' => ['nullable', 'string', 'max:2000'],
            'budget_hours' => HourBudget::rules($this->user()),
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'lead_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('status', 'active')->whereNull('deleted_at')],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * The sub projects to create, from `items`, `names`, or the single `name`; names trimmed, values not yet cleaned.
     *
     * @return list<array{name: string, values: array<mixed>, description: ?string}>
     */
    public function items(): array
    {
        $rows = $this->validated('items')
            ?? array_map(fn ($name) => ['name' => $name], $this->validated('names') ?? [$this->validated('name')]);
        $shared = (array) ($this->validated('values') ?? []);
        $items = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $own = array_filter((array) ($row['values'] ?? []), fn ($v) => $v !== null && $v !== '');
            $items[] = [
                'name' => $name,
                // An item's own value wins over the one shared by the whole batch
                'values' => array_replace($shared, $own),
                'description' => filled($row['description'] ?? null) ? trim($row['description']) : null,
            ];
        }

        return $items;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Project $project */
            $project = $this->route('project');
            /** @var SubProject|null $subProject */
            $subProject = $this->route('subProject');
            $partId = $this->filled('part_id') ? (int) $this->input('part_id') : null;
            $parts = $project->project_type_id
                ? ProjectTypePart::query()->with(['stages', 'fields'])->where('project_type_id', $project->project_type_id)->get()->keyBy('id')
                : collect();

            if ($partId === null && $parts->isNotEmpty() && ! ($subProject !== null && $subProject->part_id === null)) {
                $validator->errors()->add('part_id', __('projects::messages.sub_part_required'));

                return;
            }

            if ($partId !== null && ! $parts->has($partId)) {
                $validator->errors()->add('part_id', __('projects::messages.sub_part_unknown'));

                return;
            }

            // The kind decides which stages the tasks may use, so it is fixed once the sub project has tasks
            if ($subProject !== null && $subProject->part_id !== $partId && $subProject->tasks()->withTrashed()->exists()) {
                $validator->errors()->add('part_id', __('projects::messages.sub_part_locked'));

                return;
            }

            $fields = $partId !== null ? $parts->get($partId)->fields : collect();
            PartFields::check($validator, 'values', $this->input('values'), $fields);

            foreach ($this->input('items', []) as $i => $item) {
                PartFields::check($validator, "items.{$i}.values", $item['values'] ?? null, $fields);
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Like SubProjectPolicy::createTask: a closed project or sub project takes no new tasks
            $closed = $project->status === ProjectStatus::Done || $this->input('status') === ProjectStatus::Done->value;

            if ($subProject === null && $closed && $this->input('steps', []) !== []) {
                $validator->errors()->add('steps', __('projects::messages.steps_closed'));

                return;
            }

            $count = count($this->input('items', $this->input('names', [1])));

            if ($subProject === null && $count * count($this->input('steps', [])) > self::MAX_STAGE_TASKS) {
                $validator->errors()->add('steps', __('projects::messages.stage_tasks_max', ['max' => self::MAX_STAGE_TASKS]));

                return;
            }

            if ($subProject === null) {
                $allowed = $partId ? $parts->get($partId)->stages->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
                StageStepsRequest::checkSteps($validator, $this->input('steps', []), $allowed, $project->id);
            }
        }];
    }

    public function messages(): array
    {
        return [
            ...HourBudget::messages(),
            ...StageStepsRequest::stepMessages(),
            'name.required' => __('projects::messages.sub_name_required'),
            'name.required_without' => __('projects::messages.sub_name_required'),
            'names.required_without' => __('projects::messages.sub_name_required'),
            'names.max' => __('projects::messages.sub_names_max', ['max' => self::MAX_NAMES]),
            'names.*.required' => __('projects::messages.sub_name_required'),
            'names.*.distinct' => __('projects::messages.sub_name_twice'),
            'items.required_without_all' => __('projects::messages.sub_name_required'),
            'items.max' => __('projects::messages.sub_names_max', ['max' => self::MAX_NAMES]),
            'items.*.name.required' => __('projects::messages.sub_name_required'),
            'items.*.name.distinct' => __('projects::messages.sub_name_twice'),
            'name.required_without_all' => __('projects::messages.sub_name_required'),
            'names.required_without_all' => __('projects::messages.sub_name_required'),
        ];
    }
}
