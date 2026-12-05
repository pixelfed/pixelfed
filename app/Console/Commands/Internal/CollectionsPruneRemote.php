<?php

namespace App\Console\Commands\Internal;

use App\Services\RemoteCollectionService;
use Illuminate\Console\Command;

class CollectionsPruneRemote extends Command
{
    protected $signature = 'app:collections-prune-remote {--days=90 : Remove remote collections nobody has opened in this many days}';

    protected $description = 'Remove stored copies of remote collections that are stale, or whose owner or server is gone';

    public function handle(): int
    {
        $count = RemoteCollectionService::prune((int) $this->option('days'));

        $this->info("Removed {$count} remote collections.");

        return self::SUCCESS;
    }
}
