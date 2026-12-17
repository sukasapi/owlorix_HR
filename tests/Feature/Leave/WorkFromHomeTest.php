<?php

use App\Modules\Calendar\Enums\CalendarDayType;
use App\Modules\Calendar\Models\CalendarDay;
use App\Modules\Identity\Access\Role;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveBalance;
use App\Modules\Leave\Services\LeaveDays;
use App\Modules\Leave\Services\PendingLeave;
use App\Modules\Organization\Models\Team;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Settings\Settings;
use Tests\Feature\Attendance\Support\Desk;
use Tests\Feature\Leave\Support\LeaveFixtures;

// D31, W1 to W5. Monday 2026-09-14, 10:00 Asia/Jakarta. 2026-09-19 is a Saturday.

beforeEach(function () {
    $this->travelTo(Desk::time('2026-09-14 10:00'));
    $this->person = userWithRole(Role::Employee);
    $this->lead = userWithRole(Role::TeamLead);
    $this->admin = userWithRole(Role::Superadmin);
    Team::factory()->create(['name' => 'Animation', 'lead_user_id' => $this->lead->id])->members()->attach([$this->person->id, $this->lead->id]);
    $this->wfh = LeaveFixtures::type('wfh');
});

function askWfh(object $test, string $start, string $end, array $data = [])
{
    return $test->actingAs($test->person)->from(route('leave.mine'))->post(route('leave.store'), [
        'leave_type_id' => $test->wfh->id,
        'start_date' => $start,
        'end_date' => $end,
        'reason' => 'Menunggu teknisi internet di rumah',
        ...$data,
    ]);
}

describe('T32: asking', function () {
    it('refuses today and past dates, and takes tomorrow', function (string $start, bool $refused) {
        $response = askWfh($this, $start, $start);

        $refused
            ? $response->assertSessionHasErrors(['start_date' => 'Kerja dari rumah diajukan paling lambat sehari sebelumnya. Tanggal mulai paling cepat besok.'])
            : $response->assertSessionHasNoErrors()->assertRedirect(route('leave.mine'));

        expect(LeaveRequest::query()->count())->toBe($refused ? 0 : 1);
    })->with([
        'yesterday' => ['2026-09-13', true],
        'today' => ['2026-09-14', true],
        'tomorrow' => ['2026-09-15', false],
    ]);

    it('takes a request for one Saturday, and counts every date of a range', function () {
        askWfh($this, '2026-09-19', '2026-09-19')->assertSessionHasNoErrors();
        askWfh($this, '2026-09-24', '2026-09-28')->assertSessionHasNoErrors();

        expect(LeaveRequest::query()->orderBy('start_date')->pluck('days')->all())->toBe([1, 5]);
    });

    it('needs a reason', function () {
        askWfh($this, '2026-09-15', '2026-09-15', ['reason' => ' '])->assertSessionHasErrors('reason');
    });

    it('refuses dates that overlap leave, and leave that overlaps it', function () {
        LeaveFixtures::request($this->person, '2026-09-16', '2026-09-17', LeaveStatus::Approved);
        askWfh($this, '2026-09-17', '2026-09-18')->assertSessionHasErrors('start_date');

        LeaveFixtures::wfh($this->person, '2026-09-21', '2026-09-22', LeaveStatus::Approved);
        askWfh($this, '2026-09-22', '2026-09-23', ['leave_type_id' => LeaveFixtures::type('annual')->id])
            ->assertSessionHasErrors('start_date');
    });

    it('says who to ask when someone falls ill on a day that has already begun at home', function () {
        LeaveFixtures::wfh($this->person, '2026-09-14', '2026-09-15', LeaveStatus::Approved);

        $response = askWfh($this, '2026-09-14', '2026-09-14', ['leave_type_id' => LeaveFixtures::type('sick')->id]);

        expect($response->getSession()->get('errors')->first('start_date'))->toContain('Minta Superadmin');
    });

    it('leaves the dates free again once nobody decided in time', function () {
        LeaveFixtures::wfh($this->person, '2026-09-14', '2026-09-15');

        askWfh($this, '2026-09-14', '2026-09-14', ['leave_type_id' => LeaveFixtures::type('sick')->id])->assertSessionHasNoErrors();
    });

    it('previews calendar days, and the earliest date', function () {
        $this->actingAs($this->person)
            ->getJson(route('leave.preview', ['leave_type_id' => $this->wfh->id, 'start_date' => '2026-09-18', 'end_date' => '2026-09-21']))
            ->assertOk()->assertJson(['days' => 4, 'error' => null]);

        $this->actingAs($this->person)
            ->getJson(route('leave.preview', ['leave_type_id' => $this->wfh->id, 'start_date' => '2026-09-14', 'end_date' => '2026-09-14']))
            ->assertOk()->assertJson(['days' => null]);

        $this->actingAs($this->person)->get(route('leave.mine'))
            ->assertInertia(fn ($page) => $page
                ->where('limits.earliest_wfh', '2026-09-15')
                ->where('types.5.kind', 'work_location'));
    });

    it('leaves the form while the studio has switched it off', function () {
        app(Settings::class)->set('attendance.wfh_enabled', false);

        $this->actingAs($this->person)->get(route('leave.mine'))->assertInertia(fn ($page) => $page->has('types', 5));
        askWfh($this, '2026-09-15', '2026-09-15')->assertSessionHasErrors('leave_type_id');
    });
});

describe('T33: deciding', function () {
    it('approves until midnight before the first date, not after', function (string $at, bool $refused) {
        $leave = LeaveFixtures::wfh($this->person, '2026-09-16', '2026-09-16');
        $this->travelTo(Desk::time($at));

        $response = $this->actingAs($this->lead)->from(route('leave.approvals'))->post(route('leave.decide', $leave), ['decision' => 'approved']);

        $refused
            ? $response->assertSessionHasErrors(['leave' => 'Izin kerja dari rumah harus disetujui sebelum harinya.'])
            : $response->assertSessionHasNoErrors();

        expect($leave->refresh()->status)->toBe($refused ? LeaveStatus::Pending : LeaveStatus::Approved);
    })->with([
        'the evening before' => ['2026-09-15 23:59', false],
        'at midnight' => ['2026-09-16 00:00', true],
        'that morning' => ['2026-09-16 08:00', true],
    ]);

    it('reads as ended once the first date has come, and the command saves that', function () {
        $late = LeaveFixtures::wfh($this->person, '2026-09-15', '2026-09-16');
        $later = LeaveFixtures::wfh($this->person, '2026-09-18', '2026-09-18');
        $annual = LeaveFixtures::request($this->person, '2026-09-14', '2026-09-14');
        $pending = fn () => app(PendingLeave::class)->decidableBy($this->lead)->pluck('id')->sort()->values()->all();

        expect($pending())->toBe([$late->id, $later->id, $annual->id]);

        $this->travelTo(Desk::time('2026-09-15 00:05'));

        expect($pending())->toBe([$later->id, $annual->id]);
        $this->actingAs($this->person)->get(route('leave.mine'))
            ->assertInertia(fn ($page) => $page
                ->where('requests.1.id', $late->id)
                ->where('requests.1.status', 'expired')
                ->where('requests.1.can_cancel', false));

        // The scheduler runs it with nobody signed in
        app('auth')->forgetGuards();
        $this->artisan('leave:expire-wfh')->assertSuccessful();
        $this->artisan('leave:expire-wfh')->assertSuccessful();

        expect($late->refresh()->status)->toBe(LeaveStatus::Expired)
            ->and($later->refresh()->status)->toBe(LeaveStatus::Pending)
            ->and($annual->refresh()->status)->toBe(LeaveStatus::Pending)
            ->and(AuditLog::query()->where('action', 'leave.expired')->sole())
            ->actor_id->toBeNull()
            ->subject_id->toBe($late->id);
    });
});

describe('cancelling (W3)', function () {
    it('belongs to the person until the first date, then to Superadmin with a note', function () {
        $leave = LeaveFixtures::wfh($this->person, '2026-09-15', '2026-09-16', LeaveStatus::Approved);
        $cancel = fn ($actor, ?string $note = null) => $this->actingAs($actor)->from(route('leave.mine'))->post(route('leave.cancel', $leave), ['note' => $note]);

        $this->travelTo(Desk::time('2026-09-15 08:00'));
        $cancel($this->person)->assertSessionHasErrors(['leave' => 'Izin kerja dari rumah hanya bisa dibatalkan sendiri sebelum hari mulainya. Minta Superadmin.']);
        $cancel($this->admin)->assertSessionHasErrors('note');
        $cancel($this->admin, 'Ternyata masuk studio')->assertSessionHasNoErrors();

        expect($leave->refresh()->status)->toBe(LeaveStatus::Cancelled);
    });

    it('is free for the person the day before', function () {
        $leave = LeaveFixtures::wfh($this->person, '2026-09-15', '2026-09-16', LeaveStatus::Approved);

        $this->actingAs($this->person)->post(route('leave.cancel', $leave))->assertSessionHasNoErrors();

        expect($leave->refresh()->status)->toBe(LeaveStatus::Cancelled);
    });
});

describe('T34: a day at work, not leave', function () {
    it('stays out of the leave dates and the quota', function () {
        LeaveFixtures::wfh($this->person, '2026-09-14', '2026-09-20', LeaveStatus::Approved);
        $days = app(LeaveDays::class);

        expect($days->approvedDates([$this->person->id], '2026-09-14', '2026-09-20'))->toBe([$this->person->id => []])
            ->and($days->onDate([$this->person->id], '2026-09-14'))->toBe([])
            ->and(app(LeaveBalance::class)->for($this->person->id, 2026)['used'])->toBe(0);
    });

    it('lists its dates with who approved, weekends and holidays told apart', function () {
        CalendarDay::query()->create(['date' => '2026-09-17', 'type' => CalendarDayType::Holiday, 'name' => 'Libur', 'created_by' => $this->admin->id]);
        LeaveFixtures::wfh($this->person, '2026-09-16', '2026-09-19', LeaveStatus::Approved, ['decided_by' => $this->lead->id]);
        LeaveFixtures::wfh($this->person, '2026-09-22', '2026-09-22');

        $dates = app(LeaveDays::class)->wfhDates([$this->person->id, $this->lead->id], '2026-09-14', '2026-09-30');

        expect(array_map(fn ($d) => $d['is_workday'], $dates[$this->person->id]))
            ->toBe(['2026-09-16' => true, '2026-09-17' => false, '2026-09-18' => true, '2026-09-19' => false])
            ->and($dates[$this->person->id]['2026-09-16']['approved_by'])->toBe($this->lead->displayName())
            ->and($dates[$this->lead->id])->toBe([])
            ->and(LeaveDays::countWfh($dates[$this->person->id], []))->toBe(2)
            ->and(LeaveDays::countWfh($dates[$this->person->id], ['2026-09-19']))->toBe(3);
    });

    it('keeps its day count when the calendar changes', function () {
        $leave = LeaveFixtures::wfh($this->person, '2026-10-05', '2026-10-09', LeaveStatus::Approved);

        $this->actingAs($this->admin)
            ->post(route('calendar.days.store'), ['date' => '2026-10-07', 'type' => 'holiday', 'name' => 'Libur contoh'])
            ->assertSessionHasNoErrors();

        expect($leave->refresh()->days)->toBe(5);
    });
});

it('lets Superadmin rename the type but not turn it into leave', function () {
    $this->actingAs($this->admin)->put(route('admin.leave.types.update', $this->wfh), [
        'name' => 'WFH', 'counts_against_quota' => true, 'requires_note' => false, 'is_active' => false, 'sort' => 1,
    ])->assertSessionHasNoErrors();

    expect(LeaveType::query()->where('code', 'wfh')->sole())
        ->name->toBe('WFH')
        ->counts_against_quota->toBeFalse()
        ->requires_note->toBeTrue()
        ->is_active->toBeTrue();
});
