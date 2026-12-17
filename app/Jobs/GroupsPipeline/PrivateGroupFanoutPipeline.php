<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Services\Groups\GroupFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class PrivateGroupFanoutPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 1;

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<int, string|null>  $extra
     */
    public function __construct(
        protected int $groupId,
        protected array $activity,
        protected array $extra = []
    ) {}

    public function groupId(): int
    {
        return $this->groupId;
    }

    /**
     * @return array<string, mixed>
     */
    public function activity(): array
    {
        return $this->activity;
    }

    public function handle(): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group || ! GroupFederationService::sharesContent($group)) {
            return;
        }

        GroupFederationService::deliver(
            $group,
            $this->activity,
            [...GroupFederationService::audience($group), ...array_values(array_filter($this->extra, 'is_string'))]
        );
    }
}
