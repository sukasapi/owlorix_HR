<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\ProjectMilestone;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use Carbon\CarbonImmutable;

// docs/21: the week board on Hari ini. Late work, today and six days after it, and the person's tasks without a date.

beforeEach(function () {
    // Tuesday 15 December 2026, 10:00 in Jakarta: the board runs to Monday 21 December
    $this->travelTo(CarbonImmutable::parse('2026-12-15 03:00:00', 'UTC'));

    $this->lead = userWithRole(Role::TeamLead);
    $this->pm = userWithRole(Role::ProjectManager);
    $this->rani = userWithRole(Role::Employee);
    $this->bayu = userWithRole(Role::Employee);

    $this->project = Project::query()->create(['name' => 'DOWIE EPS 002', 'status' => ProjectStatus::Active, 'project_type_id' => projectTypeId('Serial / film animasi')]);
    $this->other = Project::query()->create(['name' => 'Iklan Kopi', 'status' => ProjectStatus::Active, 'project_type_id' => projectTypeId('Serial / film animasi')]);
    foreach ([$this->rani, $this->bayu] as $member) {
        ProjectMember::query()->create(['project_id' => $this->project->id, 'user_id' => $member->id, 'assigned_at' => now()]);
    }
    $this->sub = $this->project->subProjects()->create(['name' => 'SC01_SH01', 'status' => ProjectStatus::Active, 'lead_user_id' => $this->lead->id]);
    $this->otherSub = $this->other->subProjects()->create(['name' => 'Storyboard', 'status' => ProjectStatus::Active, 'lead_user_id' => $this->lead->id]);

    $this->meeting = ScheduleType::query()->where('name', 'Rapat')->firstOrFail();
    $this->period = ScheduleType::query()->where('name', 'Periode produksi')->firstOrFail();
});

/** @param  list<User>  $people */
function boardTask($test, string $title, ?string $due, array $people = [], array $state = [], ?SubProject $sub = null): Task
{
    $sub ??= $test->sub;
    $task = Task::query()->create([
        'project_id' => $sub->project_id,
        'sub_project_id' => $sub->id,
        'title' => $title,
        'status' => TaskStatus::Todo,
        'priority' => 'normal',
        'created_by' => $test->lead->id,
        'evidence_required' => true,
        'due_date' => $due,
    ]);
    $task->forceFill($state)->save();

    foreach ($people as $person) {
        TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $person->id, 'part_status' => PartStatus::Open, 'assigned_by' => $test->lead->id, 'assigned_at' => now()]);
    }

    return $task;
}

/** @param  list<User>  $people */
function boardSchedule($test, string $title, string $from, ?string $to = null, array $people = [], array $extra = []): Schedule
{
    $schedule = Schedule::query()->create([
        'schedule_type_id' => $test->period->id,
        'title' => $title,
        'starts_on' => $from,
        'ends_on' => $to ?? $from,
        'created_by' => $test->pm->id,
        ...$extra,
    ]);
    $schedule->people()->sync(collect($people)->pluck('id')->all());

    return $schedule;
}

function board($test, User $user, string $scope = 'mine'): array
{
    return $test->actingAs($user)->getJson(route('agenda.week', ['cakupan' => $scope]))->assertOk()->json();
}

/** @return list<string> titles on one day of the board */
function titlesOn(array $board, string $date): array
{
    return collect(collect($board['days'])->firstWhere('date', $date)['items'] ?? [])->pluck('title')->all();
}

describe('the week', function () {
    it('runs from today for seven days, with late work apart', function () {
        boardTask($this, 'Layout hari ini', '2026-12-15', [$this->rani]);
        boardTask($this, 'Animasi Senin', '2026-12-21', [$this->rani]);
        boardTask($this, 'Terlalu jauh', '2026-12-22', [$this->rani]);
        boardTask($this, 'Telat', '2026-12-10', [$this->rani]);
        boardTask($this, 'Sudah selesai', '2026-12-15', [$this->rani], ['status' => TaskStatus::Done]);
        boardTask($this, 'Masih usulan', '2026-12-15', [$this->rani], ['status' => TaskStatus::Proposed]);

        $board = board($this, $this->rani);

        expect($board['today'])->toBe('2026-12-15')
            ->and($board['until'])->toBe('2026-12-21')
            ->and(collect($board['days'])->pluck('date')->all())->toBe(['2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20', '2026-12-21'])
            ->and(titlesOn($board, '2026-12-15'))->toBe(['Layout hari ini'])
            ->and(titlesOn($board, '2026-12-21'))->toBe(['Animasi Senin'])
            ->and(collect($board['overdue']['items'])->pluck('title')->all())->toBe(['Telat'])
            ->and($board['overdue']['total'])->toBe(1);
    });

    it('shows each item with its PIC and a link', function () {
        $task = boardTask($this, 'Layout', '2026-12-16', [$this->rani, $this->bayu]);
        $this->sub->forceFill(['due_date' => '2026-12-18'])->save();

        $board = board($this, $this->lead, 'all');
        $items = collect($board['days'])->flatMap(fn ($d) => $d['items']);

        $taskItem = $items->firstWhere('key', 'task-'.$task->id);
        expect(collect($taskItem['people'])->pluck('id')->sort()->values()->all())->toBe(collect([$this->rani->id, $this->bayu->id])->sort()->values()->all())
            ->and($taskItem['href'])->toBe(route('tasks.show', $task->id, false))
            ->and($taskItem['project']['name'])->toBe('DOWIE EPS 002');

        $subItem = $items->firstWhere('key', 'sub_project-'.$this->sub->id);
        expect($subItem['people'][0]['id'])->toBe($this->lead->id)->and($subItem['date'])->toBe('2026-12-18');
    });

    it('lists the person\'s own tasks without a due date apart, only on their own view', function () {
        boardTask($this, 'Tanpa tenggat', null, [$this->rani]);

        expect(collect(board($this, $this->rani)['undated']['items'])->pluck('title')->all())->toBe(['Tanpa tenggat'])
            ->and(board($this, $this->rani, 'all')['undated'])->toBeNull();
    });
});

describe('mine and all', function () {
    it('shows only the person\'s own tasks on their own view, and colleagues\' on the project view', function () {
        boardTask($this, 'Punya Rani', '2026-12-16', [$this->rani]);
        boardTask($this, 'Punya Bayu', '2026-12-16', [$this->bayu]);
        boardTask($this, 'Belum ada pengerja', '2026-12-16');
        boardTask($this, 'Proyek lain', '2026-12-16', [$this->bayu], sub: $this->otherSub);

        expect(titlesOn(board($this, $this->rani), '2026-12-16'))->toBe(['Punya Rani'])
            ->and(titlesOn(board($this, $this->rani, 'all'), '2026-12-16'))->toBe(['Belum ada pengerja', 'Punya Bayu', 'Punya Rani']);
    });

    it('covers every open project for people who oversee projects', function () {
        boardTask($this, 'Proyek lain', '2026-12-16', [$this->bayu], sub: $this->otherSub);

        $board = board($this, $this->pm, 'all');
        expect($board['studio'])->toBeTrue()
            ->and(titlesOn($board, '2026-12-16'))->toContain('Proyek lain');

        $this->other->forceFill(['status' => ProjectStatus::Done])->save();
        expect(titlesOn(board($this, $this->pm, 'all'), '2026-12-16'))->toBe([]);
    });

    it('puts milestones of the person\'s projects and the sub projects they lead on their own view', function () {
        ProjectMilestone::query()->create(['project_id' => $this->project->id, 'name' => 'Animatic ke klien', 'kind' => 'client_review', 'due_date' => '2026-12-17', 'created_by' => $this->pm->id]);
        ProjectMilestone::query()->create(['project_id' => $this->other->id, 'name' => 'Bukan proyek Rani', 'kind' => 'internal', 'due_date' => '2026-12-17', 'created_by' => $this->pm->id]);
        ProjectMilestone::query()->create(['project_id' => $this->project->id, 'name' => 'Sudah lewat', 'kind' => 'delivery', 'due_date' => '2026-12-12', 'created_by' => $this->pm->id]);
        $this->sub->forceFill(['due_date' => '2026-12-17'])->save();

        $rani = board($this, $this->rani);
        expect(titlesOn($rani, '2026-12-17'))->toBe(['Animatic ke klien'])
            ->and(collect($rani['overdue']['items'])->pluck('title')->all())->toBe(['Sudah lewat']);

        expect(titlesOn(board($this, $this->lead), '2026-12-17'))->toBe(['SC01_SH01']);
    });
});

describe('jadwal on the board', function () {
    it('shows a jadwal for everyone on every board, and one with a PIC on the PIC\'s own view only', function () {
        boardSchedule($this, 'Rapat studio', '2026-12-16');
        boardSchedule($this, 'Review Rani', '2026-12-16', people: [$this->rani]);

        expect(titlesOn(board($this, $this->rani), '2026-12-16'))->toBe(['Rapat studio', 'Review Rani'])
            ->and(titlesOn(board($this, $this->bayu), '2026-12-16'))->toBe(['Rapat studio'])
            ->and(titlesOn(board($this, $this->bayu, 'all'), '2026-12-16'))->toBe(['Rapat studio', 'Review Rani']);
    });

    it('keeps a jadwal on the own view of the person who made it, even when they are not its PIC', function () {
        boardSchedule($this, 'Review Rani', '2026-12-16', people: [$this->rani]);

        expect(titlesOn(board($this, $this->pm), '2026-12-16'))->toBe(['Review Rani']);
    });

    it('shows a running period once, on today, and leaves out ones that are over or further out', function () {
        boardSchedule($this, 'Animasi EP03', '2026-12-01', '2027-01-10');
        boardSchedule($this, 'Sudah lewat', '2026-12-01', '2026-12-14');
        boardSchedule($this, 'Tahun depan', '2027-01-04');

        $board = board($this, $this->rani);
        $items = collect($board['days'])->flatMap(fn ($d) => $d['items']);

        expect($items->pluck('title')->all())->toBe(['Animasi EP03'])
            ->and($items->first()['date'])->toBe('2026-12-15')
            ->and($items->first()['ongoing'])->toBeTrue();
    });

    it('orders a day by jadwal with a time first, then milestones, sub projects, and tasks by priority', function () {
        boardTask($this, 'Tugas biasa', '2026-12-16', [$this->rani]);
        boardTask($this, 'Tugas mendesak', '2026-12-16', [$this->rani], ['priority' => 'urgent']);
        ProjectMilestone::query()->create(['project_id' => $this->project->id, 'name' => 'Milestone', 'kind' => 'internal', 'due_date' => '2026-12-16', 'created_by' => $this->pm->id]);
        boardSchedule($this, 'Sepanjang hari', '2026-12-16');
        boardSchedule($this, 'Rapat sore', '2026-12-16', extra: ['schedule_type_id' => $this->meeting->id, 'starts_at' => '2026-12-16 08:00:00']);
        boardSchedule($this, 'Rapat pagi', '2026-12-16', extra: ['schedule_type_id' => $this->meeting->id, 'starts_at' => '2026-12-16 02:00:00']);

        expect(titlesOn(board($this, $this->rani), '2026-12-16'))->toBe(['Rapat pagi', 'Rapat sore', 'Sepanjang hari', 'Milestone', 'Tugas mendesak', 'Tugas biasa']);
    });

    it('tells the page whether the person may add jadwal', function () {
        expect(board($this, $this->rani)['can_manage'])->toBeFalse()
            ->and(board($this, $this->pm)['can_manage'])->toBeTrue();
    });
});
