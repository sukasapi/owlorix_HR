<?php

namespace App\Modules\Leave\Console;

use App\Modules\Attendance\Support\Time;
use App\Modules\Leave\Enums\LeaveStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Shared\Audit\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ExpireWfhRequestsCommand extends Command
{
    protected $signature = 'leave:expire-wfh';

    protected $description = 'End work from home requests nobody decided before their first date';

    public function handle(Auditor $auditor): int
    {
        $today = Time::workDate(CarbonImmutable::now());
        $ended = 0;

        foreach (LeaveRequest::query()->undecidedInTime($today)->get() as $request) {
            // Someone may reject or cancel it at the same moment
            $changed = LeaveRequest::query()
                ->whereKey($request->id)
                ->where('status', LeaveStatus::Pending)
                ->update(['status' => LeaveStatus::Expired]);

            if ($changed === 1) {
                $auditor->record('leave.expired', $request, ['status' => LeaveStatus::Pending->value], ['status' => LeaveStatus::Expired->value]);
                $ended++;
            }
        }

        $this->info("Work from home requests ended undecided: {$ended}");

        return self::SUCCESS;
    }
}
