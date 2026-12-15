<?php

namespace App\Modules\Schedules;

use App\Modules\Schedules\Models\Schedule;
use App\Modules\Schedules\Models\ScheduleType;
use App\Modules\Schedules\Policies\SchedulePolicy;
use App\Modules\Schedules\Policies\ScheduleTypePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Jadwal and the week board on Hari ini (docs/21). */
class SchedulesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'schedules');

        Gate::policy(Schedule::class, SchedulePolicy::class);
        Gate::policy(ScheduleType::class, ScheduleTypePolicy::class);
    }
}
