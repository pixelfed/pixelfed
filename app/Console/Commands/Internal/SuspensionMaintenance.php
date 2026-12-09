<?php

namespace App\Console\Commands\Internal;

use App\Services\AccountSuspensionService;
use Illuminate\Console\Command;

class SuspensionMaintenance extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:suspension-maintenance';

    /**
     * @var string
     */
    protected $description = 'Lift suspensions that have ended and start deletions suspended people asked for';

    public function handle(): int
    {
        $lifted = AccountSuspensionService::liftExpired();
        $deleted = AccountSuspensionService::startDueDeletions();

        $this->info("Lifted {$lifted} suspensions, started {$deleted} deletions.");

        return self::SUCCESS;
    }
}
