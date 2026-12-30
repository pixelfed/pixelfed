<?php

namespace App\Jobs\RemoteCollectionPipeline;

use App\Models\Profile;
use App\Services\RemoteCollectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RefreshRemoteActorCollections implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public $uniqueFor = 600;

    public function __construct(public int $profileId, public string $which) {}

    public function uniqueId(): string
    {
        return $this->which.':'.$this->profileId;
    }

    public function handle(): void
    {
        $profile = Profile::query()->find($this->profileId);

        if (! $profile || $profile->domain === null) {
            return;
        }

        RemoteCollectionService::syncActor($profile, $this->which === 'pinned' ? 'pinned' : 'list');
    }
}
