<?php

namespace App\Jobs\DiscoverPipeline;

use App\Services\DiscoverRankingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RankDiscover implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public $uniqueFor = 300;

    public function uniqueId(): string
    {
        return 'discover-rank';
    }

    public function handle(): void
    {
        DiscoverRankingService::rebuild();
    }
}
