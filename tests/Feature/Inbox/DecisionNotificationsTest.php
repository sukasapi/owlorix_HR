<?php

use App\Modules\Attendance\Models\Shift;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Notifications\InboxNotification;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organization\Models\Team;
use App\Modules\Overtime\Actions\DecideOvertime;
use App\Modules\Overtime\Enums\Decision;
use App\Modules\Overtime\Enums\OvertimeStatus;
use App\Modules\Overtime\Models\OvertimeRequest;
use Illuminate\Notifications\DatabaseNotification;
use Tests\Feature\Attendance\Support\Desk;
use Tests\Feature\Leave\Support\LeaveFixtures;

// docs/19 section 2: decisions on leave, working from home, and overtime reach the person's bell.
// Monday 2026-09-14, 10:00 Asia/Jakarta.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 10:00'));
    $this->person = userWithRole(Role::Employee);
    $this->colleague = userWithRole(Role::Employee);
    $this->lead = userWithRole(Role::TeamLead);
    $this->director = userWithRole(Role::ProjectDirector);
    $this->admin = userWithRole(Role::Superadmin);
    Team::factory()->create(['name' => 'Animation', 'lead_user_id' => $this->lead->id])
        ->members()->attach([$this->person->id, $this->colleague->id, $this->lead->id]);
});

/** @return list<array{kind: string, data: array<string, mixed>}> every line in the person's bell */
function bellLines(User $user): array
{
    return DatabaseNotification::query()->where('notifiable_id', $user->id)->get()
        ->map(fn (DatabaseNotification $n) => ['kind' => $n->type, 'data' => $n->data])->all();
}

function decideLeave(object $test, User $actor, LeaveRequest $leave, string $decision, ?string $note = null)
{
    return $test->actingAs($actor)->from(route('leave.approvals'))->post(route('leave.decide', $leave), ['decision' => $decision, 'note' => $note]);
}

function finishedOvertime(User $person, string $date = '2026-09-11', array $state = []): OvertimeRequest
{
    return OvertimeRequest::factory()->create([
        'shift_id' => Shift::factory()->create(['user_id' => $person->id, 'work_date' => $date])->id,
        ...$state,
    ]);
}

describe('leave and working from home', function () {
    it('tells the person what was decided, with the note', function () {
        $annual = LeaveFixtures::request($this->person, '2026-09-21', '2026-09-22');
        $wfh = LeaveFixtures::wfh($this->person, '2026-09-16', '2026-09-16');

        decideLeave($this, $this->lead, $annual, 'approved')->assertSessionHasNoErrors();
        decideLeave($this, $this->lead, $wfh, 'rejected', 'Besok ada rekaman di studio.')->assertSessionHasNoErrors();

        $by = ['id' => $this->lead->id, 'name' => $this->lead->displayName()];
        expect(bellLines($this->person))->toEqualCanonicalizing([
            ['kind' => 'leave.approved', 'data' => [
                'leave' => ['id' => $annual->id, 'type' => $annual->type->name, 'start_date' => '2026-09-21', 'end_date' => '2026-09-22'],
                'by' => $by,
            ]],
            ['kind' => 'leave.rejected', 'data' => [
                'leave' => ['id' => $wfh->id, 'type' => $wfh->type->name, 'start_date' => '2026-09-16', 'end_date' => '2026-09-16'],
                'by' => $by,
                'note' => 'Besok ada rekaman di studio.',
            ]],
        ])->and(bellLines($this->lead))->toBe([])->and(bellLines($this->colleague))->toBe([]);
    });

    it('says nothing when the decision is refused', function () {
        $leave = LeaveFixtures::request($this->person, '2026-09-21', '2026-09-22');

        decideLeave($this, $this->lead, $leave, 'rejected')->assertSessionHasErrors('note');
        decideLeave($this, $this->colleague, $leave, 'approved')->assertForbidden();

        expect(bellLines($this->person))->toBe([]);
    });

    it('tells the person when Superadmin cancels it, not when they cancel it themselves', function () {
        $theirs = LeaveFixtures::request($this->person, '2026-09-21', '2026-09-21', LeaveStatus::Approved);
        $own = LeaveFixtures::request($this->person, '2026-09-23', '2026-09-23', LeaveStatus::Approved);

        $this->actingAs($this->admin)->post(route('leave.cancel', $theirs), ['note' => 'Dipanggil kembali untuk rilis.'])->assertSessionHasNoErrors();
        $this->actingAs($this->person)->post(route('leave.cancel', $own))->assertSessionHasNoErrors();

        expect(bellLines($this->person))->toHaveCount(1)
            ->and(bellLines($this->person)[0])
            ->kind->toBe('leave.cancelled')
            ->data->note->toBe('Dipanggil kembali untuk rilis.')
            ->data->leave->id->toBe($theirs->id)
            ->and(LeaveRequest::query()->where('status', LeaveStatus::Cancelled)->count())->toBe(2);
    });

    it('tells the person once when nobody decided in time', function () {
        $late = LeaveFixtures::wfh($this->person, '2026-09-15', '2026-09-16');
        LeaveFixtures::wfh($this->person, '2026-09-18', '2026-09-18');

        $this->travelTo(Desk::time('2026-09-15 00:05'));
        $this->artisan('leave:expire-wfh')->assertSuccessful();
        $this->artisan('leave:expire-wfh')->assertSuccessful();

        expect(bellLines($this->person))->toBe([
            ['kind' => 'leave.expired', 'data' => ['leave' => ['id' => $late->id, 'type' => $late->type->name, 'start_date' => '2026-09-15', 'end_date' => '2026-09-16']]],
        ]);
    });

    it('leaves out someone who is no longer active', function () {
        $leave = LeaveFixtures::request($this->person, '2026-09-21', '2026-09-22');
        $this->person->forceFill(['status' => UserStatus::Suspended])->save();

        $this->actingAs($this->admin)->post(route('leave.cancel', $leave), ['note' => 'Akun dinonaktifkan.'])->assertSessionHasNoErrors();

        expect($leave->refresh()->status)->toBe(LeaveStatus::Cancelled)->and(bellLines($this->person))->toBe([]);
    });

    it('shortens a long note', function () {
        $leave = LeaveFixtures::request($this->person, '2026-09-21', '2026-09-22');
        decideLeave($this, $this->lead, $leave, 'rejected', str_repeat('a', 300))->assertSessionHasNoErrors();

        expect(bellLines($this->person)[0]['data']['note'])->toBe(str_repeat('a', 160).'...')
            ->and($leave->refresh()->decision_note)->toHaveLength(300);
    });
});

describe('overtime', function () {
    it('tells the person about a decision and about a changed one', function () {
        $request = finishedOvertime($this->person);
        $decide = app(DecideOvertime::class);

        $decide($this->lead, $request, Decision::Rejected, 'Tidak ada permintaan klien');
        $decide($this->director, $request, Decision::Approved, 'Ternyata diminta klien');
        $decide($this->admin, $request, Decision::Rejected, 'Dikoreksi HR');

        expect(collect(bellLines($this->person))->map(fn ($n) => [$n['kind'], $n['data']['by']['id'], $n['data']['note'], $n['data']['work_date']])->all())
            ->toEqualCanonicalizing([
                ['overtime.rejected', $this->lead->id, 'Tidak ada permintaan klien', '2026-09-11'],
                ['overtime.changed_to_approved', $this->director->id, 'Ternyata diminta klien', '2026-09-11'],
                ['overtime.changed_to_rejected', $this->admin->id, 'Dikoreksi HR', '2026-09-11'],
            ]);
    });

    it('sends one line per person when many are approved at once', function () {
        $mine = [finishedOvertime($this->person, '2026-09-09'), finishedOvertime($this->person, '2026-09-10'), finishedOvertime($this->person, '2026-09-11')];
        $flagged = finishedOvertime($this->person, '2026-09-08', ['is_late_claim' => true]);
        $other = finishedOvertime($this->colleague);

        $this->actingAs($this->lead)->from(route('approvals.index'))->post(route('approvals.bulk'), [
            'items' => collect([...$mine, $flagged, $other])->map(fn (OvertimeRequest $r) => ['id' => $r->id, 'seen_minutes' => $r->minutes])->all(),
        ])->assertSessionHas('approvals_bulk.approved', 4);

        $by = ['id' => $this->lead->id, 'name' => $this->lead->displayName()];
        expect(bellLines($this->person))->toBe([['kind' => 'overtime.approved_many', 'data' => ['count' => 3, 'by' => $by]]])
            ->and(bellLines($this->colleague))->toBe([
                ['kind' => 'overtime.approved', 'data' => ['overtime' => ['id' => $other->id], 'work_date' => '2026-09-11', 'by' => $by]],
            ]);

        // The next single decision in the same process is not held back by the batch
        app(DecideOvertime::class)($this->lead, $flagged, Decision::Approved);
        expect(collect(bellLines($this->person))->pluck('kind')->all())->toEqualCanonicalizing(['overtime.approved_many', 'overtime.approved']);
    });

    it('tells the person when changed minutes undo the decision', function () {
        $desk = Desk::for($this, $this->person);
        $desk->send('clock_in', at: '2026-09-14 09:00');
        $desk->send('overtime_start', ['reason' => 'Render final shot 12'], '17:02');
        $desk->at('18:10');
        $desk->sync([$desk->event('idle_start', at: '18:00')])->assertOk();
        $desk->heartbeat('19:40');
        $desk->send('overtime_report', ['work_report' => 'Render shot 12'], '19:41');
        $desk->send('clock_out', at: '21:00');

        $request = OvertimeRequest::query()->sole();
        app(DecideOvertime::class)($this->lead, $request, Decision::Approved);

        $desk->at('2026-09-15 08:00');
        $desk->request('POST', "/api/v1/overtime/{$desk->shift()->id}/claim", [
            'reason' => 'Masih di meja, cek render tiap jam',
            'work_report' => 'Render shot 12 dan 13 selesai',
            'ended_at' => '2026-09-14T14:00:00Z',
        ])->assertCreated();

        expect($request->refresh()->status)->toBe(OvertimeStatus::Pending)
            ->and(collect(bellLines($this->person))->pluck('kind')->all())->toEqualCanonicalizing(['overtime.approved', 'overtime.reset'])
            ->and(collect(bellLines($this->person))->firstWhere('kind', 'overtime.reset')['data'])->toBe(['overtime' => ['id' => $request->id], 'work_date' => '2026-09-14']);
    });
});

it('opens the request a line is about', function (string $kind, array $data, Closure $page) {
    $this->person->notify(new InboxNotification($kind, $data));
    $line = DatabaseNotification::query()->where('notifiable_id', $this->person->id)->sole();

    $this->actingAs($this->person)->post(route('inbox.open', $line->id))->assertRedirect($page());

    expect($line->refresh()->read_at)->not->toBeNull();
})->with([
    'leave' => ['leave.approved', ['leave' => ['id' => 7]], fn () => route('leave.mine').'#pengajuan-7'],
    'overtime' => ['overtime.rejected', ['overtime' => ['id' => 9], 'work_date' => '2026-08-31'], fn () => route('overtime.mine', ['bulan' => '2026-08']).'#lembur-9'],
    'many at once' => ['overtime.approved_many', ['count' => 3], fn () => route('overtime.mine')],
    'a correction' => ['correction.applied', ['work_date' => '2026-08-31'], fn () => route('history', ['bulan' => '2026-08'])],
    'a correction without a date' => ['correction.applied', [], fn () => route('my-day')],
    'a kind nobody registered' => ['something.else', [], fn () => route('my-day')],
]);
