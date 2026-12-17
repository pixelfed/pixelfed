<?php

namespace App\Jobs\ProfilePipeline;

use App\Models\Status;
use App\Services\StatusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ProfileStatusCachePurge implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 900;

    public $uniqueFor = 900;

    public function __construct(public int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function handle(): void
    {
        Status::query()
            ->where('profile_id', $this->profileId)
            ->select('id')
            ->lazyById(500, 'id')
            ->each(fn (Status $status) => StatusService::del($status->id));
    }
}
