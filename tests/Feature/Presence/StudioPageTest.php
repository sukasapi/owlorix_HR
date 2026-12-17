<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\DeviceLocation;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Organization\Models\Team;
use App\Modules\Presence\Models\StatusRow;
use App\Modules\Presence\Services\StudioSnapshot;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Projects\Models\TaskWorkSession;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Attendance\Support\Desk;
use Tests\Feature\Leave\Support\LeaveFixtures;
use Tests\TestCase;

// Digital Studio (web/documentation/06, slices 1.1 and 1.3). Monday 2026-09-14, Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 08:00'));
    $this->rani = User::factory()->withRole(Role::Employee)->create(['name' => 'Rani Wulandari', 'nickname' => 'Rani', 'job_title' => 'Animator']);
    $this->bayu = User::factory()->withRole(Role::Employee)->create(['name' => 'Bayu Pratama', 'nickname' => 'Bayu']);
});

/** The page as this person sees it now, without waiting for the snapshot to run out. */
function studioFor(TestCase $test, User $viewer): array
{
    StudioSnapshot::forget();
    app('auth')->forgetGuards();

    return $test->actingAs($viewer)->get(route('studio.index'))->assertOk()->viewData('page')['props']['studio'];
}

function seenBy(TestCase $test, User $viewer, User $person): ?array
{
    return collect(studioFor($test, $viewer)['people'])->firstWhere('id', $person->id);
}

function setStatus(TestCase $test, User $person, array $data): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($person)->from(route('studio.index'))->put(route('studio.status'), $data);
}

function setNote(TestCase $test, User $person, ?string $note): TestResponse
{
    app('auth')->forgetGuards();

    return $test->actingAs($person)->from(route('studio.index'))->put(route('studio.note'), ['note' => $note]);
}

describe('access', function () {
    it('opens for every role and is the first tab of its menu item', function (Role $role) {
        $this->actingAs(userWithRole($role))->get(route('studio.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('studio/Index')
                ->where('nav', fn ($nav) => navChildren($nav, 'studio')->first() === 'studio'));
    })->with(Role::cases());

    it('keeps freelancers out of the page, the menu, and the list', function () {
        $freelancer = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Freelance]);

        $this->actingAs($freelancer)->get(route('studio.index'))->assertForbidden();
        $this->actingAs($freelancer)->put(route('studio.status'), ['status' => 'focus'])->assertForbidden();
        $this->actingAs($freelancer)->post(route('studio.help.store'), ['body' => 'Rig patah di shot 12'])->assertForbidden();
        $this->actingAs($freelancer)->get(route('my-day'))
            ->assertInertia(fn ($page) => $page->where('nav', fn ($nav) => ! navKeys($nav)->contains('studio')));

        expect(seenBy($this, $this->rani, $freelancer))->toBeNull();
    });

    it('sends guests to sign in', function () {
        $this->get(route('studio.index'))->assertRedirect(route('sign-in'));
    });

    it('leaves out people who are suspended', function () {
        $this->bayu->forceFill(['status' => UserStatus::Suspended])->save();

        expect(seenBy($this, $this->rani, $this->bayu))->toBeNull();
    });
});

describe('who is at work', function () {
    it('groups people by their day', function () {
        $left = userWithRole(Role::Employee);
        $away = userWithRole(Role::Employee);
        Desk::for($this, $left, 'PC-ANIM-01')->send('clock_in', at: '08:30');
        LeaveFixtures::request($away, '2026-09-14', '2026-09-15', LeaveStatus::Approved, 'sick');
        Desk::for($this, $this->bayu, 'PC-ANIM-02')->send('clock_in', at: '09:02');
        $this->travelTo(Desk::time('10:00'));
        Desk::for($this, $left, 'PC-ANIM-03')->send('clock_out');

        $groups = collect(studioFor($this, $this->rani)['people'])->pluck('group', 'id');

        expect($groups[$this->bayu->id])->toBe('in')
            ->and($groups[$left->id])->toBe('out')
            ->and($groups[$away->id])->toBe('away')
            ->and($groups[$this->rani->id])->toBe('not_in');
    });

    it('shows a clock-in and a clock-out at once, not after the shared snapshot runs out', function () {
        $group = function () {
            app('auth')->forgetGuards();

            return collect($this->actingAs($this->rani)->get(route('studio.index'))->viewData('page')['props']['studio']['people'])->firstWhere('id', $this->bayu->id)['group'];
        };
        $desk = Desk::for($this, $this->bayu);

        expect($group())->toBe('not_in');
        $desk->send('clock_in');
        expect($group())->toBe('in');
        $desk->send('clock_out');
        expect($group())->toBe('out');
    });

    it('calls a weekend a day off', function () {
        $this->travelTo(Desk::time('2026-09-13 10:00'));

        expect(seenBy($this, $this->rani, $this->bayu)['group'])->toBe('off');
    });

    it('says nothing about minutes, quiet PC time, PC names, clock times, or the kind of leave', function () {
        $away = userWithRole(Role::Employee);
        LeaveFixtures::request($away, '2026-09-14', '2026-09-15', LeaveStatus::Approved, 'sick');
        $desk = Desk::for($this, $this->bayu, 'PC-RAHASIA-99');
        $desk->send('clock_in', at: '09:02');
        $this->travelTo(Desk::time('11:00'));

        $studio = studioFor($this, $this->rani);
        $json = json_encode($studio);

        expect($json)->not->toContain('PC-RAHASIA')
            ->and($json)->not->toContain('T02:02')
            ->and($json)->not->toContain('idle')
            ->and($json)->not->toContain('minutes')
            ->and($json)->not->toContain(LeaveFixtures::type('sick')->name)
            ->and(collect($studio['people'])->firstWhere('id', $this->bayu->id))
            ->toHaveKeys(['id', 'name', 'full_name', 'initials', 'photo_url', 'job_title', 'teams', 'group', 'status', 'location', 'task'])
            ->toHaveCount(11);
    });

    it('asks the database the same number of questions for two people and for twelve', function () {
        $count = function () {
            StudioSnapshot::forget();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->rani)->get(route('studio.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        Desk::for($this, $this->bayu, 'PC-ANIM-01')->send('clock_in', at: '09:00');
        app('auth')->forgetGuards();
        $count();
        $few = $count();

        foreach (range(2, 11) as $i) {
            Desk::for($this, userWithRole(Role::Employee), "PC-ANIM-{$i}")->send('clock_in');
        }
        app('auth')->forgetGuards();

        expect($count())->toBe($few);
    });
});

describe('where people work', function () {
    it('says Studio only for a PC marked as one', function () {
        $marked = Desk::for($this, $this->bayu, 'PC-ANIM-01');
        $marked->device->forceFill(['location' => DeviceLocation::Studio])->save();
        $marked->send('clock_in', at: '09:00');
        $other = userWithRole(Role::Employee);
        Desk::for($this, $other, 'LAPTOP-RUMAH')->send('clock_in');

        expect(seenBy($this, $this->rani, $this->bayu)['location'])->toBe('studio')
            ->and(seenBy($this, $this->rani, $other)['location'])->toBeNull();

        $marked->send('clock_out', at: '10:00');

        expect(seenBy($this, $this->rani, $this->bayu)['location'])->toBeNull();
    });
});

describe('status and note', function () {
    it('starts as available, runs a focus for an hour, and ends by itself', function () {
        Desk::for($this, $this->bayu)->send('clock_in', at: '09:00');

        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toBe(['key' => 'available', 'note' => null, 'until_at' => null, 'room' => null]);

        setStatus($this, $this->bayu, ['status' => 'focus'])->assertSessionHasNoErrors()->assertRedirect(route('studio.index'));

        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toBe(['key' => 'focus', 'note' => null, 'until_at' => '2026-09-14T03:00:00.000Z', 'room' => null]);

        Desk::for($this, $this->bayu)->heartbeat('10:01');

        expect(seenBy($this, $this->rani, $this->bayu)['status']['key'])->toBe('available');
    });

    it('takes the length of a focus, only one of the choices, and only for a focus', function () {
        Desk::for($this, $this->bayu)->send('clock_in', at: '09:00');

        setStatus($this, $this->bayu, ['status' => 'focus', 'minutes' => 120])->assertSessionHasNoErrors();
        expect(seenBy($this, $this->bayu, $this->bayu)['status']['until_at'])->toBe('2026-09-14T04:00:00.000Z');

        setStatus($this, $this->bayu, ['status' => 'focus', 'minutes' => 600])->assertSessionHasErrors('minutes');
        setStatus($this, $this->bayu, ['status' => 'sleeping'])->assertSessionHasErrors('status');

        setStatus($this, $this->bayu, ['status' => 'break', 'minutes' => 180])->assertSessionHasNoErrors();
        expect(seenBy($this, $this->bayu, $this->bayu)['status'])->toMatchArray(['key' => 'break', 'until_at' => '2026-09-14T03:00:00.000Z']);
    });

    it('keeps a note until the status changes', function () {
        Desk::for($this, $this->bayu)->send('clock_in', at: '09:00');

        setNote($this, $this->bayu, '  review   animatik ')->assertSessionHasNoErrors();
        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toMatchArray(['key' => 'available', 'note' => 'review animatik']);

        setStatus($this, $this->bayu, ['status' => 'meeting']);
        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toMatchArray(['key' => 'meeting', 'note' => null]);

        // The note leaves the time the status ends as it was
        setNote($this, $this->bayu, 'ruang besar');
        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toMatchArray(['key' => 'meeting', 'note' => 'ruang besar', 'until_at' => '2026-09-14T03:00:00.000Z']);

        setNote($this, $this->bayu, '');
        expect(seenBy($this, $this->rani, $this->bayu)['status']['note'])->toBeNull();

        setNote($this, $this->bayu, str_repeat('a', 81))->assertSessionHasErrors('note');
    });

    it('refuses both for someone who is not clocked in', function () {
        setStatus($this, $this->bayu, ['status' => 'focus'])->assertSessionHasErrors('status');
        setNote($this, $this->bayu, 'di rumah')->assertSessionHasErrors('note');

        expect(StatusRow::query()->count())->toBe(0);
    });

    it('starts clean in the next shift and keeps no history', function () {
        $desk = Desk::for($this, $this->bayu);
        $desk->send('clock_in', at: '09:00');
        setStatus($this, $this->bayu, ['status' => 'focus', 'minutes' => 180]);
        $desk->send('clock_out', at: '09:30');

        expect(seenBy($this, $this->rani, $this->bayu)['status'])->toBeNull();

        $desk->send('clock_in', at: '10:00');

        expect(seenBy($this, $this->rani, $this->bayu)['status']['key'])->toBe('available')
            ->and(StatusRow::query()->count())->toBe(1);
    });
});

describe('what someone works on', function () {
    beforeEach(function () {
        $this->lead = userWithRole(Role::TeamLead);
        $this->team = Team::factory()->create(['name' => 'Animation', 'lead_user_id' => $this->lead->id]);
        $this->team->members()->attach($this->bayu);

        $project = Project::query()->create(['name' => 'Film Pendek', 'status' => ProjectStatus::Active]);
        $this->colleague = userWithRole(Role::Employee);
        ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $this->colleague->id, 'assigned_at' => now()]);

        $sub = $project->subProjects()->create(['name' => 'Episode 1', 'status' => ProjectStatus::Active]);
        $this->task = Task::query()->create(['project_id' => $project->id, 'sub_project_id' => $sub->id, 'title' => 'Animasi shot 010', 'status' => TaskStatus::InProgress, 'priority' => 'normal', 'created_by' => $this->lead->id]);
        TaskAssignee::query()->create(['task_id' => $this->task->id, 'user_id' => $this->bayu->id, 'part_status' => PartStatus::Open, 'assigned_by' => $this->lead->id, 'assigned_at' => now()]);

        Desk::for($this, $this->bayu)->send('clock_in', at: '09:00');
        TaskWorkSession::query()->create(['task_id' => $this->task->id, 'user_id' => $this->bayu->id, 'started_at' => now()]);
    });

    it('shows the task to the person, their lead, people on the project, and whoever oversees projects', function () {
        $expected = ['id' => $this->task->id, 'title' => 'Animasi shot 010', 'project' => 'Film Pendek'];

        foreach ([$this->bayu, $this->lead, $this->colleague, userWithRole(Role::ProjectDirector)] as $viewer) {
            expect(seenBy($this, $viewer, $this->bayu)['task'])->toBe($expected);
        }
    });

    it('hides it from everyone else', function () {
        expect(seenBy($this, $this->rani, $this->bayu)['task'])->toBeNull()
            ->and(seenBy($this, userWithRole(Role::TeamLead), $this->bayu)['task'])->toBeNull();
    });
});

describe('agenda', function () {
    it('lists the jadwal of today, timed ones first, and says which include the viewer', function () {
        $type = ScheduleType::query()->where('name', 'Render')->value('id');
        $make = fn (array $data) => Schedule::query()->create(['schedule_type_id' => $type, 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-14', 'created_by' => $this->rani->id, ...$data]);
        $make(['title' => 'Render malam']);
        $review = $make(['title' => 'Review klien', 'starts_at' => Desk::time('13:00'), 'ends_at' => Desk::time('14:00')]);
        $review->people()->attach($this->rani);
        $make(['title' => 'Besok', 'starts_on' => '2026-09-15', 'ends_on' => '2026-09-15']);

        $agenda = collect(studioFor($this, $this->rani)['agenda']);

        expect($agenda->pluck('title')->all())->toBe(['Review klien', 'Render malam'])
            ->and($agenda->pluck('mine')->all())->toBe([true, false]);
    });
});
