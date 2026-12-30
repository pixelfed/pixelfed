<?php

namespace App\Jobs\RemoteStarterKitPipeline;

use App\Models\Profile;
use App\Services\RemoteStarterKitService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RefreshRemoteActorKits implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public $uniqueFor = 600;

    public function __construct(public int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function handle(): void
    {
        $profile = Profile::query()->find($this->profileId);

        if (! $profile || $profile->domain === null) {
            return;
        }

        RemoteStarterKitService::syncActor($profile);
    }
}
