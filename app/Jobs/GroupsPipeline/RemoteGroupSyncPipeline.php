<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Services\Groups\GroupRemoteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RemoteGroupSyncPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 300;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(protected int $groupId, protected bool $backfill = false) {}

    public function uniqueId(): string
    {
        return $this->groupId.':'.(int) $this->backfill;
    }

    public function handle(): void
    {
        $group = Group::query()->find($this->groupId);

        if ($group) {
            GroupRemoteService::sync($group, $this->backfill);
        }
    }
}
