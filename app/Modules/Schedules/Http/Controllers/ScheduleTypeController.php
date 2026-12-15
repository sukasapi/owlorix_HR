<?php

namespace App\Modules\Schedules\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Schedules\Http\Requests\ScheduleTypeRequest;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jenis jadwal in Pengaturan (docs/21): Superadmin decides which kinds Project Managers and Directors can pick, and
 * for each kind whether it has a time of day and whether it may span several days.
 */
class ScheduleTypeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage', ScheduleType::class);

        return Inertia::render('admin/schedule-types/Index', [
            'types' => ScheduleType::query()->withCount('schedules')->orderBy('name')->get()->map(fn (ScheduleType $t) => [
                ...$t->toOption(),
                'schedules_count' => $t->schedules_count,
            ])->values(),
        ]);
    }

    public function store(ScheduleTypeRequest $request, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ScheduleType::class);

        $data = $request->validated();

        $type = DB::transaction(function () use ($data, $auditor) {
            $type = ScheduleType::query()->create([
                'name' => $data['name'],
                'uses_time' => (bool) $data['uses_time'],
                'multi_day' => (bool) $data['multi_day'],
                'is_active' => true,
            ]);
            $auditor->record('schedule_type.created', $type, null, $this->snapshot($type));

            return $type;
        });

        return back()->with('status', __('schedules::messages.type_created', ['name' => $type->name]));
    }

    public function update(ScheduleTypeRequest $request, ScheduleType $type, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ScheduleType::class);

        $data = $request->validated();
        $before = $this->snapshot($type);

        $type->forceFill([
            'name' => $data['name'],
            'uses_time' => (bool) $data['uses_time'],
            'multi_day' => (bool) $data['multi_day'],
            'is_active' => (bool) ($data['is_active'] ?? $type->is_active),
        ]);

        if (! $type->isDirty()) {
            return back();
        }

        DB::transaction(function () use ($type, $before, $auditor) {
            $type->save();
            $auditor->record('schedule_type.updated', $type, $before, $this->snapshot($type));
        });

        $message = match (true) {
            $before['is_active'] && ! $type->is_active => 'type_deactivated',
            ! $before['is_active'] && $type->is_active => 'type_activated',
            default => 'type_updated',
        };

        return back()->with('status', __('schedules::messages.'.$message, ['name' => $type->name]));
    }

    /** Only a kind no jadwal uses can go; a used one stays for those entries and can be switched off instead. */
    public function destroy(ScheduleType $type, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('manage', ScheduleType::class);

        $used = $type->schedules()->count();

        if ($used > 0) {
            throw ValidationException::withMessages([
                'type' => trans_choice('schedules::messages.type_in_use', $used, ['count' => $used, 'name' => $type->name]),
            ]);
        }

        DB::transaction(function () use ($type, $auditor) {
            $auditor->record('schedule_type.deleted', $type, $this->snapshot($type), null);
            $type->delete();
        });

        return back()->with('status', __('schedules::messages.type_deleted', ['name' => $type->name]));
    }

    /** @return array{name: string, uses_time: bool, multi_day: bool, is_active: bool} */
    private function snapshot(ScheduleType $type): array
    {
        return ['name' => $type->name, 'uses_time' => $type->uses_time, 'multi_day' => $type->multi_day, 'is_active' => $type->is_active];
    }
}
