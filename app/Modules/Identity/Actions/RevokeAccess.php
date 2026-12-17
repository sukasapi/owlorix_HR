<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\WebHandoff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signs a person out everywhere: desktop device tokens (Sanctum), web sessions stored in the database, and unused
 * links from the desktop app to the web. One session or token can be kept, for someone changing their own password.
 *
 * A desktop app whose token is gone keeps its unsent events and sends them after the next sign-in (docs/06).
 */
class RevokeAccess
{
    /** @return array{tokens: int, sessions: int} */
    public function __invoke(User $user, ?string $keepSession = null, ?int $keepToken = null): array
    {
        $tokens = $user->tokens()
            ->when($keepToken !== null, fn ($query) => $query->whereKeyNot($keepToken))
            ->delete();

        $sessions = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($keepSession !== null, fn ($query) => $query->where('id', '!=', $keepSession))
            ->delete();

        WebHandoff::query()->where('user_id', $user->id)->whereNull('used_at')->delete();

        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return ['tokens' => (int) $tokens, 'sessions' => (int) $sessions];
    }
}
