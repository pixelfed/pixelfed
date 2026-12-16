<?php

namespace App\Jobs\ProfilePipeline;

use App\Models\Profile;
use App\Services\Federation\RemoteProfileCountsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RemoteProfileCountsPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 60;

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
        $profile = Profile::query()->find($this->profileId);

        if ($profile) {
            RemoteProfileCountsService::sync($profile);
        }
    }
}
