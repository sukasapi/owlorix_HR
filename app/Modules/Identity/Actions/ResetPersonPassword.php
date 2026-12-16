<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Auth\TemporaryPassword;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Facades\DB;

class ResetPersonPassword
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RevokeAccess $revoke,
    ) {}

    /**
     * Returns the new temporary password. It is shown once and never stored in plain text. The person is signed out on
     * the web and on every PC, so a reset also ends access for someone who got in with the old password.
     */
    public function __invoke(User $user): string
    {
        $password = TemporaryPassword::generate();

        DB::transaction(function () use ($user, $password) {
            $before = ['must_change_password' => $user->must_change_password];

            $user->forceFill([
                'password' => $password,
                'must_change_password' => true,
                'temporary_password_expires_at' => TemporaryPassword::expiresAt(),
                'password_changed_at' => null,
            ])->save();

            $revoked = ($this->revoke)($user);

            $this->auditor->record('user.password_reset', $user, $before, [
                'must_change_password' => true,
                'tokens_revoked' => $revoked['tokens'],
                'sessions_revoked' => $revoked['sessions'],
            ]);
        });

        return $password;
    }
}
