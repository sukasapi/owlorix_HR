<?php

namespace App\Modules\Announcements\Services;

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Models\AnnouncementRead;
use App\Modules\Attendance\Support\Time;
use App\Modules\Identity\Models\User;
use App\Modules\Inbox\Notifications\InboxNotification;
use App\Modules\Presence\Services\StudioAccess;
use App\Modules\Shared\Audit\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Writing, changing, and deleting announcements, the bell for important ones, and the read marks. */
class Publisher
{
    public const KIND = 'announcement.important';

    public function __construct(private readonly Auditor $auditor) {}

    /** @param  array{title: string, body: string, important: bool, expires_on: ?string}  $data */
    public function publish(User $author, array $data): Announcement
    {
        return DB::transaction(function () use ($author, $data) {
            $announcement = Announcement::query()->create([
                ...$data,
                'revision' => 1,
                'published_at' => CarbonImmutable::now(),
                'created_by' => $author->id,
            ]);
            $this->auditor->record('announcement.created', $announcement, null, $this->snapshot($announcement));

            if ($announcement->important) {
                $this->ring($announcement);
            }

            return $announcement;
        });
    }

    /**
     * People are asked to read it when it becomes important, or when the writer asks again after a change that
     * matters. A corrected typo leaves the read marks as they are.
     *
     * @param  array{title: string, body: string, important: bool, expires_on: ?string}  $data
     */
    public function change(Announcement $announcement, array $data, bool $askAgain): void
    {
        DB::transaction(function () use ($announcement, $data, $askAgain) {
            $announcement = Announcement::query()->lockForUpdate()->findOrFail($announcement->id);
            $before = $this->snapshot($announcement);
            $wasImportant = $announcement->important;
            $announcement->fill($data);
            $ask = $announcement->important && (! $wasImportant || $askAgain);

            if ($announcement->isDirty(['title', 'body'])) {
                $announcement->edited_at = CarbonImmutable::now();
            }

            if ($ask) {
                $announcement->revision++;
            }

            if (! $announcement->isDirty()) {
                return;
            }

            $announcement->save();
            $this->auditor->record('announcement.updated', $announcement, $before, $this->snapshot($announcement));

            if ($ask && $announcement->isCurrent(Time::workDate(CarbonImmutable::now()))) {
                $this->bells($announcement)->delete();
                $this->ring($announcement);
            }
        });
    }

    /** Takes its line out of every bell too, so nobody opens a notification about something that is gone. */
    public function delete(Announcement $announcement): void
    {
        DB::transaction(function () use ($announcement) {
            $this->auditor->record('announcement.deleted', $announcement, $this->snapshot($announcement), null);
            $this->bells($announcement)->delete();
            $announcement->delete();
        });
    }

    /**
     * "Sudah saya baca". Marks the bell line as read too.
     *
     * @return bool false when people were asked to read it again after this person's page was loaded
     */
    public function markRead(Announcement $announcement, User $user, int $revision): bool
    {
        return DB::transaction(function () use ($announcement, $user, $revision) {
            $announcement = Announcement::query()->lockForUpdate()->findOrFail($announcement->id);

            if ($revision !== $announcement->revision) {
                return false;
            }

            $waiting = Announcement::query()
                ->whereKey($announcement->id)
                ->waitingFor($user, Time::workDate(CarbonImmutable::now()))
                ->exists();

            // A second click, or one that is over or no longer important: nothing to record
            if ($waiting) {
                AnnouncementRead::query()->upsert(
                    [['announcement_id' => $announcement->id, 'user_id' => $user->id, 'revision' => $revision, 'read_at' => Time::db(CarbonImmutable::now())]],
                    ['announcement_id', 'user_id'],
                    ['revision', 'read_at'],
                );
            }

            $this->bells($announcement)
                ->where('notifiable_type', $user->getMorphClass())
                ->where('notifiable_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            return true;
        });
    }

    private function ring(Announcement $announcement): void
    {
        Notification::send(
            StudioAccess::people()->whereKeyNot($announcement->created_by ?? 0)->get(),
            new InboxNotification(self::KIND, ['announcement' => ['id' => $announcement->id, 'title' => $announcement->title]]),
        );
    }

    /** @return Builder<DatabaseNotification> */
    private function bells(Announcement $announcement): Builder
    {
        return DatabaseNotification::query()->where('type', self::KIND)->where('data->announcement->id', $announcement->id);
    }

    /** @return array<string, mixed> */
    private function snapshot(Announcement $announcement): array
    {
        return [
            'title' => $announcement->title,
            'body' => $announcement->body,
            'important' => $announcement->important,
            'revision' => $announcement->revision,
            'expires_on' => $announcement->expires_on?->toDateString(),
        ];
    }
}
