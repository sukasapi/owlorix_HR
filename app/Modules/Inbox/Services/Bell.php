<?php

namespace App\Modules\Inbox\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Notifications\InboxNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Puts one line in a person's bell by the rules of docs/19 section 2: nobody is told about their own action, and only
 * active people are told. Call it inside the transaction of the change, so a change that rolls back leaves no line.
 */
class Bell
{
    public const NOTE_LENGTH = 160;

    /**
     * @param  array<string, mixed>  $data  names as they are now; the browser makes the sentence from them
     * @param  ?User  $by  null when nobody did it, such as a request that ran out of time
     */
    public function ring(int $userId, string $kind, array $data, ?User $by = null, ?string $note = null): void
    {
        if ($by?->id === $userId) {
            return;
        }

        $person = User::query()->active()->find($userId);

        if ($person === null) {
            return;
        }

        $note = trim((string) $note);

        Notification::send($person, new InboxNotification($kind, [
            ...$data,
            ...($by === null ? [] : ['by' => ['id' => $by->id, 'name' => $by->displayName()]]),
            ...($note === '' ? [] : ['note' => Str::limit($note, self::NOTE_LENGTH)]),
        ]));
    }
}
