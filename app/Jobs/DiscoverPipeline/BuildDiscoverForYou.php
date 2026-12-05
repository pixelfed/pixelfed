<?php

namespace App\Jobs\DiscoverPipeline;

use App\Models\Profile;
use App\Services\DiscoverFeedService;
use App\Services\DiscoverPersonalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class BuildDiscoverForYou implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    public $uniqueFor = 600;

    public function __construct(public int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function handle(): void
    {
        if (! Profile::query()->whereKey($this->profileId)->whereNull('status')->exists()) {
            DiscoverPersonalService::forget($this->profileId);

            return;
        }

        if (! DiscoverFeedService::personalizes(DiscoverFeedService::settings($this->profileId))) {
            DiscoverPersonalService::forget($this->profileId);

            return;
        }

        DiscoverPersonalService::build($this->profileId);
    }
}
