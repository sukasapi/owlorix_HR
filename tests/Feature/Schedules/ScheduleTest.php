<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Shared\Audit\AuditLog;
use Carbon\CarbonImmutable;

// docs/21: Project Managers, Project Directors, and Superadmin set jadwal; Superadmin sets the kinds.

beforeEach(function () {
    // Tuesday 15 December 2026, 10:00 in Jakarta
    $this->travelTo(CarbonImmutable::parse('2026-12-15 03:00:00', 'UTC'));

    $this->pm = userWithRole(Role::ProjectManager);
    $this->rani = userWithRole(Role::Employee);
    $this->project = Project::query()->create(['name' => 'DOWIE EPS 002', 'status' => ProjectStatus::Active, 'project_type_id' => projectTypeId('Serial / film animasi')]);

    // Seeded kinds: Rapat (time, one day), Render (time, several days), Periode produksi (no time, several days)
    $this->meeting = ScheduleType::query()->where('name', 'Rapat')->firstOrFail();
    $this->render = ScheduleType::query()->where('name', 'Render')->firstOrFail();
    $this->period = ScheduleType::query()->where('name', 'Periode produksi')->firstOrFail();
});

function scheduleInput(array $overrides = []): array
{
    return [
        'title' => 'Review animatic dengan klien',
        'starts_on' => '2026-12-16',
        'start_time' => '10:00',
        'end_time' => '11:30',
        ...$overrides,
    ];
}

describe('who may set jadwal', function () {
    it('lets Project Managers, Project Directors, and Superadmin add one', function (Role $role) {
        $this->actingAs(userWithRole($role))
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat '.$role->value]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect(Schedule::query()->where('title', 'Rapat '.$role->value)->exists())->toBeTrue();
    })->with([Role::ProjectManager, Role::ProjectDirector, Role::Superadmin]);

    it('refuses Team Leads and members', function (Role $role) {
        $this->actingAs(userWithRole($role))
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id]))
            ->assertForbidden();

        $this->actingAs(userWithRole($role))->getJson(route('schedules.options'))->assertForbidden();
        expect(Schedule::query()->count())->toBe(0);
    })->with([Role::TeamLead, Role::Employee]);

    it('lets everyone who sees projects read a project\'s jadwal', function () {
        $this->actingAs($this->rani)->getJson(route('schedules.project', $this->project))->assertOk()->assertJsonPath('can_manage', false);
        $this->actingAs($this->pm)->getJson(route('schedules.project', $this->project))->assertOk()->assertJsonPath('can_manage', true);
    });
});

describe('the shape of a jadwal follows its kind', function () {
    it('stores studio times in UTC, with its project, PIC, and an audit entry', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput([
                'schedule_type_id' => $this->meeting->id,
                'project_id' => $this->project->id,
                'people' => [$this->rani->id],
                'note' => '  Bawa storyboard terbaru  ',
            ]))
            ->assertSessionHasNoErrors();

        $schedule = Schedule::query()->with('people')->firstOrFail();

        expect($schedule->starts_on->format('Y-m-d'))->toBe('2026-12-16')
            ->and($schedule->ends_on->format('Y-m-d'))->toBe('2026-12-16')
            ->and($schedule->starts_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-16 03:00')
            ->and($schedule->ends_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-16 04:30')
            ->and($schedule->project_id)->toBe($this->project->id)
            ->and($schedule->people->pluck('id')->all())->toBe([$this->rani->id])
            ->and($schedule->note)->toBe('Bawa storyboard terbaru')
            ->and($schedule->created_by)->toBe($this->pm->id);

        $log = AuditLog::query()->where('action', 'schedule.created')->firstOrFail();
        expect($log->after['people'])->toBe([$this->rani->id])->and($log->after['title'])->toBe('Review animatic dengan klien');
    });

    it('needs a start time for a kind with a time, and an end after the start', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'start_time' => '', 'end_time' => '']))
            ->assertSessionHasErrors('start_time');

        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'start_time' => '14:00', 'end_time' => '13:00']))
            ->assertSessionHasErrors('end_time');

        expect(Schedule::query()->count())->toBe(0);
    });

    it('keeps a one-day kind on one day even when an end date is sent', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'ends_on' => '2026-12-20']))
            ->assertSessionHasNoErrors();

        expect(Schedule::query()->firstOrFail()->ends_on->format('Y-m-d'))->toBe('2026-12-16');
    });

    it('lets a timed period end on a later day at an earlier hour', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->render->id, 'title' => 'Render EP02', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-18', 'start_time' => '18:00', 'end_time' => '09:00']))
            ->assertSessionHasNoErrors();

        $schedule = Schedule::query()->firstOrFail();
        expect($schedule->ends_on->format('Y-m-d'))->toBe('2026-12-18')
            ->and($schedule->ends_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-18 02:00');
    });

    it('drops the times of a kind without a time, and refuses an end before the start', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->period->id, 'title' => 'Animasi EP03', 'starts_on' => '2026-12-14', 'ends_on' => '2027-01-08']))
            ->assertSessionHasNoErrors();

        $schedule = Schedule::query()->firstOrFail();
        expect($schedule->starts_at)->toBeNull()->and($schedule->ends_at)->toBeNull()->and($schedule->ends_on->format('Y-m-d'))->toBe('2027-01-08');

        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->period->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-10']))
            ->assertSessionHasErrors('ends_on');

        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->period->id, 'starts_on' => '2026-12-14', 'ends_on' => '2028-12-14']))
            ->assertSessionHasErrors('ends_on');
    });

    it('may have no project', function () {
        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat studio bulanan']))
            ->assertSessionHasNoErrors();

        expect(Schedule::query()->firstOrFail()->project_id)->toBeNull();
    });

    it('offers only kinds that are switched on, but keeps the kind of an existing entry', function () {
        $schedule = Schedule::query()->create(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'starts_at' => '2026-12-16 03:00:00', 'created_by' => $this->pm->id]);
        $this->meeting->forceFill(['is_active' => false])->save();

        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id]))
            ->assertSessionHasErrors('schedule_type_id');

        $this->actingAs($this->pm)
            ->put(route('schedules.update', $schedule), scheduleInput(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat produksi']))
            ->assertSessionHasNoErrors();

        expect($schedule->refresh()->title)->toBe('Rapat produksi');

        $options = $this->actingAs($this->pm)->getJson(route('schedules.options'))->assertOk()->json();
        expect(collect($options['types'])->pluck('name'))->not->toContain('Rapat')
            ->and(collect($options['people'])->pluck('id'))->toContain($this->rani->id);
    });

    it('refuses someone who left as a new PIC, but keeps one already on the entry', function () {
        $left = userWithRole(Role::Employee);
        $schedule = Schedule::query()->create(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'starts_at' => '2026-12-16 03:00:00', 'created_by' => $this->pm->id]);
        $schedule->people()->sync([$left->id]);
        $left->forceFill(['status' => UserStatus::Left])->save();

        $this->actingAs($this->pm)
            ->post(route('schedules.store'), scheduleInput(['schedule_type_id' => $this->meeting->id, 'people' => [$left->id]]))
            ->assertSessionHasErrors('people.0');

        $this->actingAs($this->pm)
            ->put(route('schedules.update', $schedule), scheduleInput(['schedule_type_id' => $this->meeting->id, 'people' => [$left->id, $this->rani->id]]))
            ->assertSessionHasNoErrors();

        expect($schedule->people()->pluck('users.id')->sort()->values()->all())->toBe(collect([$left->id, $this->rani->id])->sort()->values()->all());
    });

    it('deletes one and writes it to the audit log', function () {
        $schedule = Schedule::query()->create(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'created_by' => $this->pm->id]);
        $schedule->people()->sync([$this->rani->id]);

        $this->actingAs($this->pm)->delete(route('schedules.destroy', $schedule))->assertSessionHasNoErrors();

        expect(Schedule::query()->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'schedule.deleted')->firstOrFail()->before['people'])->toBe([$this->rani->id]);
    });
});

describe('the project tab', function () {
    it('lists what is coming or running, then the latest ones that are over', function () {
        $make = fn (string $title, string $from, string $to) => Schedule::query()->create(['schedule_type_id' => $this->period->id, 'project_id' => $this->project->id, 'title' => $title, 'starts_on' => $from, 'ends_on' => $to, 'created_by' => $this->pm->id]);
        $make('Selesai', '2026-12-01', '2026-12-10');
        $make('Berjalan', '2026-12-10', '2026-12-20');
        $make('Nanti', '2027-01-05', '2027-01-06');

        $json = $this->actingAs($this->rani)->getJson(route('schedules.project', $this->project))->assertOk()->json();

        expect(collect($json['upcoming'])->pluck('title')->all())->toBe(['Berjalan', 'Nanti'])
            ->and(collect($json['past'])->pluck('title')->all())->toBe(['Selesai'])
            ->and($json['upcoming'][0]['href'])->toContain('bagian=schedules');
    });
});

describe('jenis jadwal in Pengaturan', function () {
    it('is for Superadmin only', function () {
        $this->actingAs($this->pm)->get(route('admin.schedule-types.index'))->assertForbidden();
        $this->actingAs(userWithRole(Role::Superadmin))->get(route('admin.schedule-types.index'))->assertOk();
    });

    it('adds, edits, and switches a kind off', function () {
        $admin = userWithRole(Role::Superadmin);

        $this->actingAs($admin)->post(route('admin.schedule-types.store'), ['name' => '  Kirim   file ', 'uses_time' => false, 'multi_day' => false])->assertSessionHasNoErrors();
        $type = ScheduleType::query()->where('name', 'Kirim file')->firstOrFail();
        expect($type->uses_time)->toBeFalse()->and($type->is_active)->toBeTrue();

        $this->actingAs($admin)->put(route('admin.schedule-types.update', $type), ['name' => 'Kirim file', 'uses_time' => true, 'multi_day' => false, 'is_active' => false])->assertSessionHasNoErrors();
        expect($type->refresh()->uses_time)->toBeTrue()->and($type->is_active)->toBeFalse();

        $this->actingAs($admin)->post(route('admin.schedule-types.store'), ['name' => 'Kirim file', 'uses_time' => false, 'multi_day' => false])->assertSessionHasErrors('name');
    });

    it('deletes only a kind no jadwal uses', function () {
        $admin = userWithRole(Role::Superadmin);
        Schedule::query()->create(['schedule_type_id' => $this->meeting->id, 'title' => 'Rapat', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'created_by' => $this->pm->id]);

        $this->actingAs($admin)->delete(route('admin.schedule-types.destroy', $this->meeting))->assertSessionHasErrors('type');
        $this->actingAs($admin)->delete(route('admin.schedule-types.destroy', $this->period))->assertSessionHasNoErrors();

        expect(ScheduleType::query()->whereKey($this->meeting->id)->exists())->toBeTrue()
            ->and(ScheduleType::query()->whereKey($this->period->id)->exists())->toBeFalse();
    });
});
