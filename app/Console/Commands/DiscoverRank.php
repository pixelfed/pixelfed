<?php

namespace App\Console\Commands;

use App\Services\DiscoverRankingService;
use Illuminate\Console\Command;

class DiscoverRank extends Command
{
    /**
     * @var string
     */
    protected $signature = 'discover:rank';

    /**
     * @var string
     */
    protected $description = 'Rebuild the Discover grid, Trending and category lists';

    public function handle(): int
    {
        $lists = DiscoverRankingService::rebuild();

        $this->info(sprintf(
            'Discover: %d for you, %d trending, %d categories',
            count($lists['for_you']),
            count($lists['trending']),
            count($lists['categories'])
        ));

        return self::SUCCESS;
    }
}
