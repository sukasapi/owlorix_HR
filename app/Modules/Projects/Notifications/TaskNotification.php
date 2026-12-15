<?php

namespace App\Modules\Projects\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Something happened to a task that one person should know about (docs/19 section 2): stored in the database and
 * listed in the bell panel. `$kind` is the notification type, such as `task.assigned`; the data holds names as they
 * were at that moment, so a renamed task still reads the way it did.
 */
class TaskNotification extends Notification
{
    /** @param  array<string, mixed>  $data */
    public function __construct(
        public readonly string $kind,
        public readonly array $data,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
