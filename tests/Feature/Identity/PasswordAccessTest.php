<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Auth\TemporaryPassword;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\WebHandoff;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Attendance\Support\Desk;

const NEW_PASSWORD = 'awan-9-sungai-3-baru';

function storedSession(User $user): string
{
    $id = Str::random(40);
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    return $id;
}

function unusedHandoff(User $user): WebHandoff
{
    $device = Device::query()->firstOrCreate(['id' => 'PC-ANIM-07:3f9c'], ['hostname' => 'PC-ANIM-07', 'app_version' => '0.1.2', 'last_seen_at' => now()]);

    return WebHandoff::query()->create([
        'token_hash' => hash('sha256', Str::random(48)),
        'user_id' => $user->id,
        'device_id' => $device->id,
        'expires_at' => now()->addMinute(),
    ]);
}

describe('changing your own password', function () {
    it('signs out the other browser and keeps this one, with sessions in the database', function () {
        config(['session.driver' => 'database']);
        $cookie = config('session.cookie');
        $user = userWithRole(Role::Employee);

        $browser = function (?string $session = null) use ($cookie) {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            auth()->forgetGuards();
            $this->flushHeaders();

            return $session === null ? $this : $this->withCookie($cookie, $session);
        };
        $signIn = fn () => $browser(Str::random(40))
            ->post(route('sign-in.store'), ['username' => $user->username, 'password' => 'password-for-tests'])
            ->assertRedirect(route('my-day'))
            ->getCookie($cookie)->getValue();

        $here = $signIn();
        $elsewhere = $signIn();
        expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toContain($here, $elsewhere);

        $after = $browser($here)
            ->put(route('password.update'), ['current_password' => 'password-for-tests', 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])
            ->assertRedirect(route('my-day'))
            ->getCookie($cookie)->getValue();

        expect($after)->not->toBe($here);
        $browser($after)->get(route('my-day'))->assertOk();
        $browser($elsewhere)->get(route('my-day'))->assertRedirect(route('sign-in'));
        $browser($here)->get(route('my-day'))->assertRedirect(route('sign-in'));
    });

    it('drops desktop tokens, other sessions and unused desktop links, and audits the counts', function () {
        $user = userWithRole(Role::Employee);
        $bystander = userWithRole(Role::Employee);
        foreach ([$user, $bystander] as $owner) {
            $owner->createToken('PC-ANIM-07');
            storedSession($owner);
            unusedHandoff($owner);
        }

        $this->actingAs($user)
            ->put(route('password.update'), ['current_password' => 'password-for-tests', 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])
            ->assertSessionHas('status', __('auth.password_changed_others'));

        expect($user->tokens()->count())->toBe(0)
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(WebHandoff::query()->where('user_id', $user->id)->count())->toBe(0)
            ->and($bystander->tokens()->count())->toBe(1)
            ->and(DB::table('sessions')->where('user_id', $bystander->id)->count())->toBe(1)
            ->and(WebHandoff::query()->where('user_id', $bystander->id)->count())->toBe(1);

        $log = AuditLog::query()->where('action', 'user.password_changed')->sole();
        expect($log->actor_id)->toBe($user->id)
            ->and($log->after)->toEqual(['tokens_revoked' => 1, 'sessions_revoked' => 1])
            ->and(json_encode($log->after))->not->toContain(NEW_PASSWORD);
    });

    it('says only that the password changed when nothing else was signed in', function () {
        $this->actingAs(userWithRole(Role::Employee))
            ->put(route('password.update'), ['current_password' => 'password-for-tests', 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])
            ->assertSessionHas('status', __('auth.password_changed'));
    });

    it('signs nobody out when the current password is wrong', function () {
        $user = userWithRole(Role::Employee);
        $user->createToken('PC-ANIM-07');
        storedSession($user);

        $this->actingAs($user)
            ->put(route('password.update'), ['current_password' => 'wrong-password', 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])
            ->assertSessionHasErrors('current_password');

        expect($user->tokens()->count())->toBe(1)
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);
    });

    it('keeps the PC where the change was made and signs out the other PC and the web', function () {
        $user = userWithRole(Role::Employee);
        $desk = Desk::for($this, $user);
        $other = Desk::for($this, $user, 'PC-LIGHT-02');
        storedSession($user);

        $desk->request('POST', '/api/v1/auth/password', [
            'current_password' => 'password-for-tests',
            'password' => NEW_PASSWORD,
            'password_confirmation' => NEW_PASSWORD,
        ])->assertOk();

        $desk->request('GET', '/api/v1/me/shift')->assertOk();
        $other->request('GET', '/api/v1/me/shift')->assertUnauthorized();
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    });
});

describe('a temporary password', function () {
    it('stops working on the web and the desktop app after its time, and says who to ask', function () {
        $user = User::factory()->mustChangePassword()->withRole(Role::Employee)->create();
        $user->forceFill(['temporary_password_expires_at' => TemporaryPassword::expiresAt()])->save();
        $device = ['username' => $user->username, 'password' => 'password-for-tests', 'device_id' => 'PC-ANIM-07:3f9c', 'hostname' => 'PC-ANIM-07', 'app_version' => '0.1.2'];

        $this->travel(23)->hours();
        $this->postJson('/api/v1/auth/device-login', $device)->assertOk();

        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/device-login', $device)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username' => __('auth.temporary_password_expired')]);
        $this->from(route('sign-in'))
            ->post(route('sign-in.store'), ['username' => $user->username, 'password' => 'password-for-tests'])
            ->assertSessionHasErrors(['username' => __('auth.temporary_password_expired')]);
        $this->assertGuest();
    });

    it('does not reveal the expiry to someone with a wrong password', function () {
        $user = User::factory()->mustChangePassword()->withRole(Role::Employee)->create();
        $user->forceFill(['temporary_password_expires_at' => now()->subHour()])->save();

        $this->from(route('sign-in'))
            ->post(route('sign-in.store'), ['username' => $user->username, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['username' => __('auth.failed')]);
    });

    it('has no time limit when it was issued before limits existed', function () {
        $user = User::factory()->mustChangePassword()->withRole(Role::Employee)->create();
        $this->travel(90)->days();

        $this->post(route('sign-in.store'), ['username' => $user->username, 'password' => 'password-for-tests']);

        $this->assertAuthenticatedAs($user);
    });

    it('clears the limit once the person sets their own password', function () {
        $user = User::factory()->mustChangePassword()->withRole(Role::Employee)->create();
        $user->forceFill(['temporary_password_expires_at' => TemporaryPassword::expiresAt()])->save();

        $this->actingAs($user)
            ->put(route('password.update'), ['current_password' => 'password-for-tests', 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD]);

        expect($user->refresh()->temporary_password_expires_at)->toBeNull()
            ->and($user->must_change_password)->toBeFalse();
    });
});
