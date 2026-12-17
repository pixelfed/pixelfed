<?php

namespace App\Console\Commands\Internal;

use App\Services\RemoteStarterKitService;
use Illuminate\Console\Command;

class StarterKitsPruneRemote extends Command
{
    protected $signature = 'app:starter-kits-prune-remote {--days=30 : Remove kits from other servers nobody has opened in this many days}';

    protected $description = 'Remove stored copies of starter kits from other servers that are stale, or whose owner is gone';

    public function handle(): int
    {
        $count = RemoteStarterKitService::prune((int) $this->option('days'));

        $this->info("Removed {$count} starter kits from other servers.");

        return self::SUCCESS;
    }
}
