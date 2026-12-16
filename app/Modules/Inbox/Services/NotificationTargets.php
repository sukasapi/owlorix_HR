<?php

namespace App\Modules\Inbox\Services;

use Closure;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Where opening a notification goes, registered by the module that sends it (in its provider), so the feed does not
 * have to know every module.
 */
class NotificationTargets
{
    /** @var array<string, Closure(DatabaseNotification): string> */
    private static array $targets = [];

    /** @param  string  $prefix  the start of the kind, such as `help.` */
    public static function register(string $prefix, Closure $target): void
    {
        self::$targets[$prefix] = $target;
    }

    public static function for(DatabaseNotification $notification): ?string
    {
        foreach (self::$targets as $prefix => $target) {
            if (str_starts_with((string) $notification->type, $prefix)) {
                return $target($notification);
            }
        }

        return null;
    }
}
