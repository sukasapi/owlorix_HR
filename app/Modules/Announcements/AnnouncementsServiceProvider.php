<?php

namespace App\Modules\Announcements;

use App\Modules\Announcements\Models\Announcement;
use App\Modules\Announcements\Policies\AnnouncementPolicy;
use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Presence\Services\StudioAccess;
use App\Modules\Shared\Navigation\Navigation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Pengumuman: what Management tells the whole studio, and who has read the important ones. */
class AnnouncementsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'announcements');

        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Navigation::condition('announcements', StudioAccess::allows(...));
        NotificationTargets::register('announcement.', fn () => route('announcements.index'));
    }
}
