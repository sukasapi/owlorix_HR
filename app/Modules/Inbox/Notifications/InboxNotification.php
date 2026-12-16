<?php

namespace App\Modules\Inbox\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One line in the bell panel for any module: `$kind` such as `help.asked` names the sentence (lang `inbox`), the data
 * holds names as they were at that moment. Where it leads is registered with NotificationTargets.
 */
class InboxNotification extends Notification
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
