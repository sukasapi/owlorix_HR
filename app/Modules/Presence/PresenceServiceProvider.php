<?php

namespace App\Modules\Presence;

use App\Modules\Attendance\Models\Shift;
use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Presence\Console\EscalateHelpCommand;
use App\Modules\Presence\Services\StudioAccess;
use App\Modules\Presence\Services\StudioSnapshot;
use App\Modules\Shared\Navigation\Navigation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/** Digital Studio: who is at work, statuses, and requests for help. */
class PresenceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'presence');

        Navigation::condition('studio', StudioAccess::allows(...));
        NotificationTargets::register('help.', fn () => route('studio.index'));

        // Someone who clocks in and opens the page at once is already at work there. Heartbeats save the shift too, and
        // change nothing that shows
        $forget = fn () => DB::afterCommit(StudioSnapshot::forget(...));
        Shift::created($forget);
        Shift::updated(fn (Shift $shift) => $shift->wasChanged(['clock_in_at', 'clock_out_at']) ? $forget() : null);

        if ($this->app->runningInConsole()) {
            $this->commands([EscalateHelpCommand::class]);
        }

        // The shared hosting cron runs every 5 minutes
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('presence:escalate-help')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
