<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Program;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Programs (docs/18 section 9.1): a name over related projects, such as the episodes of one series. They are made
 * from the project form; here they are renamed or removed. A program with projects (deleted ones included) stays.
 */
class ProgramController extends Controller
{
    public const NAME_MAX = 120;

    public function update(Request $request, Program $program, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', Program::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.self::NAME_MAX, 'not_regex:/[\x00-\x1F\x7F]/', Rule::unique('programs', 'name')->ignore($program->id)],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => __('projects::messages.program_name_required'),
            'name.unique' => __('projects::messages.program_name_taken'),
        ]);

        DB::transaction(function () use ($program, $data, $auditor) {
            $before = $program->only(['name', 'description']);
            $program->forceFill(['name' => trim($data['name']), 'description' => $data['description'] ?? null])->save();
            $auditor->record('program.updated', $program, $before, $program->only(['name', 'description']));
        });

        return back()->with('status', __('projects::messages.program_updated', ['name' => $program->name]));
    }

    public function destroy(Program $program, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', Program::class);

        DB::transaction(function () use ($program, $auditor) {
            Program::query()->whereKey($program->id)->lockForUpdate()->first();
            $used = $program->projects()->withTrashed()->count();

            if ($used > 0) {
                throw ValidationException::withMessages([
                    'program' => trans_choice('projects::messages.program_in_use', $used, ['count' => $used, 'name' => $program->name]),
                ]);
            }

            $auditor->record('program.deleted', $program, $program->only(['name', 'description']), null);
            $program->delete();
        });

        return back()->with('status', __('projects::messages.program_deleted', ['name' => $program->name]));
    }

    /**
     * The program the project form asks for: an existing `program_id`, or `new_program` by name (an existing program
     * with that name, in any case, is reused). Null clears it; `false` means the form did not touch it.
     *
     * @param  array<string, mixed>  $data  validated project form
     */
    public static function resolve(array $data, User $by, Auditor $auditor): int|false|null
    {
        $name = trim((string) ($data['new_program'] ?? ''));

        if ($name !== '') {
            // The name is unique and compared without case; two forms naming the same new program get the same one
            $program = Program::query()->where('name', $name)->first()
                ?? Program::query()->createOrFirst(['name' => $name], ['created_by' => $by->id]);

            if ($program->wasRecentlyCreated) {
                $auditor->record('program.created', $program, null, ['name' => $program->name]);
            }

            return $program->id;
        }

        if (! array_key_exists('program_id', $data)) {
            return false;
        }

        return $data['program_id'] === null ? null : (int) $data['program_id'];
    }

    /**
     * Shared rules for the project forms.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'program_id' => ['sometimes', 'nullable', 'integer', Rule::exists('programs', 'id')],
            'new_program' => ['sometimes', 'nullable', 'string', 'max:'.self::NAME_MAX, 'not_regex:/[\x00-\x1F\x7F]/'],
        ];
    }

    /** @return list<array{id: int, name: string, description: ?string}> */
    public static function options(): array
    {
        return Program::query()->orderBy('name')->get()
            ->map(fn (Program $p) => ['id' => $p->id, 'name' => $p->name, 'description' => $p->description])
            ->values()->all();
    }
}
