<?php

namespace App\Console\Commands;

use App\Services\DiscoverFeedService;
use Illuminate\Console\Command;

class DiscoverPrune extends Command
{
    /**
     * @var string
     */
    protected $signature = 'discover:prune';

    /**
     * @var string
     */
    protected $description = 'Remove Discover hides older than six months';

    public function handle(): int
    {
        $this->info('Removed '.DiscoverFeedService::prune().' old Discover hides');

        return self::SUCCESS;
    }
}
