<?php

namespace App\Modules\Overtime;

use App\Modules\Attendance\Events\ShiftRecalculated;
use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Overtime\Listeners\SyncOvertimeRequest;
use App\Modules\Overtime\Services\OvertimeNotifier;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class OvertimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request: approving many at once collects what DecideOvertime reports
        $this->app->scoped(OvertimeNotifier::class);
    }

    public function boot(): void
    {
        Event::listen(ShiftRecalculated::class, SyncOvertimeRequest::class);

        // The month of the shift, so overtime from long ago is on the page that opens
        NotificationTargets::register('overtime.', function (DatabaseNotification $notification) {
            $id = data_get($notification->data, 'overtime.id');
            $date = data_get($notification->data, 'work_date');

            return route('overtime.mine', is_string($date) ? ['bulan' => substr($date, 0, 7)] : []).(is_int($id) ? "#lembur-{$id}" : '');
        });
    }
}
