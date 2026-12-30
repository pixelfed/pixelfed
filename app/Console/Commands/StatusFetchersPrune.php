<?php

namespace App\Console\Commands;

use App\Services\Status\StatusFetcherService;
use Illuminate\Console\Command;

class StatusFetchersPrune extends Command
{
    protected $signature = 'app:status-fetchers-prune {--days=180}';

    protected $description = 'Forget which servers fetched a post once the fetch is older than the retention window';

    public function handle(): int
    {
        $removed = StatusFetcherService::prune(max(1, (int) $this->option('days')));

        $this->info("Removed {$removed} fetch records.");

        return self::SUCCESS;
    }
}
