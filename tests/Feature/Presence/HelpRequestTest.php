<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Team;
use App\Modules\Presence\Enums\HelpStatus;
use App\Modules\Presence\Models\HelpRequest;
use App\Modules\Presence\Services\HelpDesk;
use App\Modules\Presence\Services\StudioSnapshot;
use App\Modules\Projects\Enums\PartStatus;
use App\Modules\Projects\Enums\ProjectStatus;
use App\Modules\Projects\Enums\TaskStatus;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMember;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\TaskAssignee;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Attendance\Support\Desk;
use Tests\TestCase;

// Butuh bantuan on Digital Studio (web/documentation/06, slice 1.4). Monday 2026-09-14, Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 10:00'));
    $this->lead = userWithRole(Role::TeamLead);
    $this->bayu = User::factory()->withRole(Role::Employee)->create(['name' => 'Bayu Pratama', 'nickname' => 'Bayu']);
    $this->teammate = userWithRole(Role::Employee);
    $this->stranger = userWithRole(Role::Employee);

    $team = Team::factory()->create(['name' => 'Animation', 'lead_user_id' => $this->lead->id]);
    $team->members()->attach([$this->bayu->id, $this->teammate->id]);
});

function askHelp(TestCase $test, User $person, string $body = 'Rig tangan kiri patah di shot 12', ?int $taskId = null): TestResponse
{
    return $test->actingAs($person)->from(route('studio.index'))->post(route('studio.help.store'), ['body' => $body, 'task_id' => $taskId]);
}

/** @return array{own: ?array, asking: list<array>, helping: list<array>} */
function helpSeenBy(TestCase $test, User $viewer): array
{
    StudioSnapshot::forget();

    return $test->actingAs($viewer)->get(route('studio.index'))->assertOk()->viewData('page')['props']['studio']['help'];
}

function helpTask(User $worker, User $subLead): Task
{
    $project = Project::query()->create(['name' => 'Film Pendek', 'status' => ProjectStatus::Active]);
    ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $worker->id, 'assigned_at' => now()]);
    $sub = $project->subProjects()->create(['name' => 'Episode 1', 'status' => ProjectStatus::Active, 'lead_user_id' => $subLead->id]);
    $task = Task::query()->create(['project_id' => $project->id, 'sub_project_id' => $sub->id, 'title' => 'Animasi shot 012', 'status' => TaskStatus::InProgress, 'priority' => 'normal', 'created_by' => $subLead->id]);
    TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $worker->id, 'part_status' => PartStatus::Open, 'assigned_by' => $subLead->id, 'assigned_at' => now()]);

    return $task;
}

describe('asking', function () {
    it('shows the request to the team and the lead, not to people who work elsewhere', function () {
        askHelp($this, $this->bayu)->assertSessionHasNoErrors()->assertRedirect(route('studio.index'));

        expect(helpSeenBy($this, $this->bayu))->own->toMatchArray(['body' => 'Rig tangan kiri patah di shot 12', 'status' => 'open', 'taken_by' => null])->asking->toBe([])
            ->and(helpSeenBy($this, $this->teammate)['asking'])->toHaveCount(1)
            ->and(helpSeenBy($this, $this->lead)['asking'][0]['person']['name'])->toBe('Bayu')
            ->and(helpSeenBy($this, userWithRole(Role::ProjectDirector))['asking'])->toHaveCount(1)
            ->and(helpSeenBy($this, $this->stranger)['asking'])->toBe([]);
    });

    it('reaches people on the project of the task, and links the task for them', function () {
        $subLead = userWithRole(Role::TeamLead);
        $task = helpTask($this->bayu, $subLead);
        ProjectMember::query()->create(['project_id' => $task->project_id, 'user_id' => $this->stranger->id, 'assigned_at' => now()]);

        askHelp($this, $this->bayu, taskId: $task->id)->assertSessionHasNoErrors();

        expect(helpSeenBy($this, $this->stranger)['asking'][0]['task'])->toBe(['id' => $task->id, 'title' => 'Animasi shot 012', 'project' => 'Film Pendek'])
            // In the team but not on the project: the request, without the task
            ->and(helpSeenBy($this, $this->teammate)['asking'][0]['task'])->toBeNull()
            ->and($subLead->notifications()->where('type', 'help.asked')->count())->toBe(1);
    });

    it('tells the lead once, in the inbox, and opens Digital Studio from there', function () {
        askHelp($this, $this->bayu);

        $notification = $this->lead->notifications()->sole();
        expect($notification->type)->toBe('help.asked')
            ->and($notification->data)->toMatchArray(['by' => ['id' => $this->bayu->id, 'name' => 'Bayu'], 'body' => 'Rig tangan kiri patah di shot 12'])
            ->and($this->teammate->notifications()->count())->toBe(0);

        $this->actingAs($this->lead)->post(route('inbox.open', $notification->id))->assertRedirect(route('studio.index'));
    });

    it('goes to whoever oversees projects when the person has no lead', function () {
        $director = userWithRole(Role::ProjectDirector);

        askHelp($this, $this->stranger);

        expect($director->notifications()->where('type', 'help.asked')->count())->toBe(1)
            ->and($this->lead->notifications()->count())->toBe(0);
    });

    it('takes one request at a time and needs a real sentence', function () {
        askHelp($this, $this->bayu, '  a  ')->assertSessionHasErrors('body');
        askHelp($this, $this->bayu, str_repeat('a', 201))->assertSessionHasErrors('body');
        askHelp($this, $this->bayu)->assertSessionHasNoErrors();
        askHelp($this, $this->bayu, 'Satu lagi yang lain')->assertSessionHasErrors('body');

        expect(HelpRequest::query()->count())->toBe(1);
    });

    it('refuses a task that is not theirs', function () {
        $task = helpTask($this->stranger, $this->lead);

        askHelp($this, $this->bayu, taskId: $task->id)->assertSessionHasErrors('task_id');

        expect(HelpRequest::query()->count())->toBe(0);
    });
});

describe('helping', function () {
    beforeEach(function () {
        askHelp($this, $this->bayu);
        $this->help = HelpRequest::query()->sole();
    });

    it('is taken by the first person who offers, and the asker hears who it is', function () {
        $this->actingAs($this->teammate)->post(route('studio.help.take', $this->help))->assertRedirect();
        $this->actingAs($this->lead)->post(route('studio.help.take', $this->help))->assertSessionHas('status', __('presence::messages.taken_by_other'));

        expect($this->help->fresh())->status->toBe(HelpStatus::Taken)->taken_by->toBe($this->teammate->id)
            ->and($this->bayu->notifications()->sole()->type)->toBe('help.taken')
            ->and(helpSeenBy($this, $this->bayu)['own']['taken_by']['id'])->toBe($this->teammate->id)
            ->and(helpSeenBy($this, $this->teammate))->helping->toHaveCount(1)->asking->toBe([])
            ->and(helpSeenBy($this, $this->lead)['asking'])->toBe([]);
    });

    it('cannot be taken by the asker or by someone it is not for', function () {
        $this->actingAs($this->bayu)->post(route('studio.help.take', $this->help))->assertForbidden();
        $this->actingAs($this->stranger)->post(route('studio.help.take', $this->help))->assertForbidden();

        expect($this->help->fresh()->status)->toBe(HelpStatus::Open);
    });

    it('is closed by the asker or the helper, nobody else, and then leaves the page', function () {
        $this->actingAs($this->teammate)->post(route('studio.help.resolve', $this->help))->assertForbidden();
        $this->actingAs($this->teammate)->post(route('studio.help.take', $this->help));
        $this->actingAs($this->lead)->post(route('studio.help.resolve', $this->help))->assertForbidden();
        $this->actingAs($this->teammate)->post(route('studio.help.resolve', $this->help))->assertRedirect();

        expect($this->help->fresh())->status->toBe(HelpStatus::Resolved)->resolved_at->not->toBeNull()
            ->and(helpSeenBy($this, $this->bayu)['own'])->toBeNull();

        // Closed, so the next one can be asked
        askHelp($this, $this->bayu, 'Sekarang rig kaki kanan')->assertSessionHasNoErrors();
        $this->actingAs($this->bayu)->post(route('studio.help.resolve', HelpRequest::query()->latest('id')->first()))->assertRedirect();
        expect(HelpRequest::query()->where('status', HelpStatus::Resolved)->count())->toBe(2);
    });

    it('cannot be taken once it is closed or older than a day', function () {
        $this->travelTo(Desk::time('2026-09-15 10:01'));
        $this->actingAs($this->teammate)->post(route('studio.help.take', $this->help))->assertForbidden();

        expect(helpSeenBy($this, $this->teammate)['asking'])->toBe([])
            ->and(helpSeenBy($this, $this->bayu)['own'])->toBeNull();
    });
});

describe('count in the menu', function () {
    it('counts what the person could answer, without their own', function () {
        askHelp($this, $this->bayu);
        $badge = fn (User $user) => ((array) $this->actingAs($user)->get(route('my-day'))->viewData('page')['props']['nav_badges'])['studio'] ?? 0;

        expect($badge($this->teammate))->toBe(1)
            ->and($badge($this->lead))->toBe(1)
            ->and($badge($this->bayu))->toBe(0)
            ->and($badge($this->stranger))->toBe(0);

        app(HelpDesk::class)->take(HelpRequest::query()->sole(), $this->teammate);

        expect($badge($this->lead))->toBe(0);
    });
});

describe('a request nobody takes', function () {
    it('goes to the lead again after 30 minutes, once', function () {
        askHelp($this, $this->bayu);

        $this->travelTo(Desk::time('2026-09-14 10:29'));
        $this->artisan('presence:escalate-help')->assertSuccessful();
        expect($this->lead->notifications()->where('type', 'help.waiting')->count())->toBe(0);

        $this->travelTo(Desk::time('2026-09-14 10:30'));
        $this->artisan('presence:escalate-help')->assertSuccessful();
        $this->artisan('presence:escalate-help')->assertSuccessful();
        expect($this->lead->notifications()->where('type', 'help.waiting')->count())->toBe(1);
    });

    it('stays quiet when someone is helping', function () {
        askHelp($this, $this->bayu);
        $this->actingAs($this->teammate)->post(route('studio.help.take', HelpRequest::query()->sole()));

        $this->travelTo(Desk::time('2026-09-14 11:00'));
        $this->artisan('presence:escalate-help')->assertSuccessful();

        expect($this->lead->notifications()->where('type', 'help.waiting')->count())->toBe(0);
    });
});
