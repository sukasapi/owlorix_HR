<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Console\SettleShiftsCommand;
use App\Modules\Attendance\Events\ShiftRecalculated;
use App\Modules\Attendance\Listeners\RecalculateShiftsForCalendarChange;
use App\Modules\Attendance\Listeners\RecalculateShiftsForCancelledWfh;
use App\Modules\Attendance\Listeners\SyncShiftReviews;
use App\Modules\Calendar\Events\CalendarDatesChanged;
use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Leave\Events\WfhCancelled;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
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

        NotificationTargets::register('correction.', function (DatabaseNotification $notification) {
            $date = data_get($notification->data, 'work_date');

            return is_string($date) && preg_match('/^\d{4}-\d{2}/', $date)
                ? route('history', ['bulan' => substr($date, 0, 7)])
                : route('my-day');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SettleShiftsCommand::class]);
        }

        // Shared hosting cron runs every 5 minutes. States are already correct on read; this only saves them.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('attendance:settle')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
