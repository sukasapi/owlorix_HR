<?php

namespace App\Modules\Leave;

use App\Modules\Calendar\Events\CalendarDatesChanged;
use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Leave\Console\ExpireWfhRequestsCommand;
use App\Modules\Leave\Listeners\RecountLeaveDays;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Server messages live in the module (`__('leave::messages.key')`). A calendar change recounts the workdays of
 * open and approved requests, so a holiday added later gives the day back.
 */
class LeaveServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'leave');

        Event::listen(CalendarDatesChanged::class, RecountLeaveDays::class);

        NotificationTargets::register('leave.', function (DatabaseNotification $notification) {
            $id = data_get($notification->data, 'leave.id');

            return route('leave.mine').(is_int($id) ? "#pengajuan-{$id}" : '');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireWfhRequestsCommand::class]);
        }

        // At 00.05 in Jakarta, and every hour after it, so a night the server was down is caught up the same morning
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('leave:expire-wfh')->hourlyAt(5)->withoutOverlapping();
        });
    }
}
