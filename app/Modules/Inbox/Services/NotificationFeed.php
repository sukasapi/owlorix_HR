<?php

namespace App\Modules\Inbox\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Task;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A person's stored notifications for the bell (docs/19 section 2): the newest LIMIT, read or not, and where each
 * one leads. The words are put together in the browser from the kind and its data, so they follow the person's
 * language.
 */
class NotificationFeed
{
    public const LIMIT = 30;

    public function unread(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /** @return list<array{id: string, kind: string, data: array<string, mixed>, read: bool, at: ?string}> */
    public function latest(User $user): array
    {
        return $user->notifications()
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'kind' => $n->type,
                'data' => is_array($n->data) ? $n->data : [],
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Where opening a notification goes. A task that was deleted since goes to Tugas saya instead of a missing page.
     */
    public function target(DatabaseNotification $notification): string
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $kind = $notification->type;
        $taskId = isset($data['task']['id']) && is_int($data['task']['id']) ? $data['task']['id'] : null;

        if (str_starts_with($kind, 'task.')) {
            return $taskId !== null && Task::query()->whereKey($taskId)->exists()
                ? route('tasks.show', $taskId)
                : route('projects.mine');
        }

        if ($kind === 'correction.applied' && is_string($data['work_date'] ?? null) && preg_match('/^\d{4}-\d{2}/', $data['work_date'])) {
            return route('history', ['bulan' => substr($data['work_date'], 0, 7)]);
        }

        return NotificationTargets::for($notification) ?? route('my-day');
    }
}
