<?php

namespace App\Modules\Schedules;

use App\Modules\Schedules\Models\MeetingRoom;
use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Policies\MeetingRoomPolicy;
use App\Modules\Schedules\Policies\SchedulePolicy;
use App\Modules\Schedules\Policies\ScheduleTypePolicy;
use App\Modules\Schedules\Services\MeetingLinks;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Jadwal and the week board on Hari ini (docs/21), and the rooms jadwal take place in (docs/24). */
class SchedulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request: the list of domains is read once for all the addresses on a page
        $this->app->scoped(MeetingLinks::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'schedules');

        Gate::policy(Schedule::class, SchedulePolicy::class);
        Gate::policy(ScheduleType::class, ScheduleTypePolicy::class);
        Gate::policy(MeetingRoom::class, MeetingRoomPolicy::class);
    }
}
