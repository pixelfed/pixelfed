<?php

namespace App\Jobs\ProfilePipeline;

use App\Models\Profile;
use App\Services\AccountService;
use App\Services\Federation\ProfileBackfillCrawler;
use App\Services\Federation\ProfileBackfillService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ProfileBackfillPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 300;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(protected int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function profileId(): int
    {
        return $this->profileId;
    }

    public function handle(): void
    {
        $found = 0;

        try {
            $profile = Profile::query()->find($this->profileId);

            if ($profile && ProfileBackfillService::enabled() && ProfileBackfillService::eligible($profile)) {
                $found = (new ProfileBackfillCrawler($profile))->run();
            }
        } finally {
            ProfileBackfillService::finish($this->profileId, $found);

            if ($found > 0) {
                AccountService::del($this->profileId);
            }
        }
    }

    public function failed(?\Throwable $e): void
    {
        ProfileBackfillService::finish($this->profileId, 0);
    }
}
