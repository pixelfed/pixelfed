<?php

namespace App\Jobs\ProfilePipeline;

use App\Models\Profile;
use App\Services\Account\AccountStatService;
use App\Services\AccountService;
use App\Services\Federation\ProfileBackfillCrawler;
use App\Services\Federation\ProfileBackfillService;
use App\Services\Federation\RemoteProfileCountsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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
                $this->refreshCounts($profile);
            }
        } finally {
            ProfileBackfillService::finish($this->profileId, $found);
        }
    }

    private function refreshCounts(Profile $profile): void
    {
        try {
            AccountStatService::reconcileProfileCounts($profile->fresh() ?? $profile, ['statuses']);
            RemoteProfileCountsService::sync($profile->fresh() ?? $profile);
        } catch (\Throwable $e) {
            Log::info('ProfileBackfillPipeline: counts not refreshed', ['profile_id' => $profile->id, 'error' => $e->getMessage()]);
        } finally {
            Cache::forget('profile:status_count:'.$profile->id);
            AccountService::del($profile->id);
        }
    }

    public function failed(?\Throwable $e): void
    {
        ProfileBackfillService::finish($this->profileId, 0);
    }
}
