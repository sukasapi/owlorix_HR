<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Console\SettleShiftsCommand;
use App\Modules\Attendance\Events\ShiftRecalculated;
use App\Modules\Attendance\Listeners\RecalculateShiftsForCalendarChange;
use App\Modules\Attendance\Listeners\RecalculateShiftsForCancelledWfh;
use App\Modules\Attendance\Listeners\SyncShiftReviews;
use App\Modules\Calendar\Events\CalendarDatesChanged;
use App\Modules\Leave\Events\WfhCancelled;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'attendance');

        Event::listen(CalendarDatesChanged::class, RecalculateShiftsForCalendarChange::class);
        Event::listen(WfhCancelled::class, RecalculateShiftsForCancelledWfh::class);
        Event::listen(ShiftRecalculated::class, SyncShiftReviews::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SettleShiftsCommand::class]);
        }

        // Shared hosting cron runs every 5 minutes. States are already correct on read; this only saves them.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('attendance:settle')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
