<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\Auditor;
use Illuminate\Support\Facades\DB;

/**
 * A person replaces their own password. Every other browser and PC is signed out, so whoever knew the old password
 * loses access; the place where the change was made stays signed in.
 */
class ChangeOwnPassword
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RevokeAccess $revoke,
    ) {}

    /** @return array{tokens: int, sessions: int} What was signed out */
    public function __invoke(User $user, string $password, ?string $keepSession = null, ?int $keepToken = null): array
    {
        return DB::transaction(function () use ($user, $password, $keepSession, $keepToken) {
            $user->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'temporary_password_expires_at' => null,
                'password_changed_at' => now(),
            ])->save();

            $revoked = ($this->revoke)($user, $keepSession, $keepToken);

            $this->auditor->record('user.password_changed', $user, null, [
                'tokens_revoked' => $revoked['tokens'],
                'sessions_revoked' => $revoked['sessions'],
            ], $user->id);

            return $revoked;
        });
    }
}
