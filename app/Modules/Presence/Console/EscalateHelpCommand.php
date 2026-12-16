<?php

namespace App\Modules\Presence\Console;

use App\Modules\Presence\Services\HelpDesk;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class EscalateHelpCommand extends Command
{
    protected $signature = 'presence:escalate-help';

    protected $description = 'Remind the leads once of requests for help that nobody has taken';

    public function handle(HelpDesk $desk): int
    {
        $this->info('Requests sent to the leads again: '.$desk->escalate(CarbonImmutable::now()));

        return self::SUCCESS;
    }
}
