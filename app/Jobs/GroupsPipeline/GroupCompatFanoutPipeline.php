<?php

namespace App\Jobs\GroupsPipeline;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Models\Group;
use App\Services\Groups\GroupDialectService;
use App\Services\Groups\GroupFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupCompatFanoutPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 1;

    /**
     * @param  array<string, mixed>  $object
     */
    public function __construct(
        protected int $groupId,
        protected array $object
    ) {}

    public function groupId(): int
    {
        return $this->groupId;
    }

    /**
     * @return array<string, mixed>
     */
    public function object(): array
    {
        return $this->object;
    }

    public function handle(): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group || ! $group->local || ! GroupFederationService::sharesContent($group)) {
            return;
        }

        $inboxes = GroupDialectService::memberInboxes($group, (bool) $group->is_private);

        if (! $group->is_private && $inboxes[GroupDialectService::MICROBLOG] !== []) {
            GroupFederationService::deliver($group, GroupActivityBuilder::boost($group, $this->object), $inboxes[GroupDialectService::MICROBLOG]);
        }

        $add = $inboxes[GroupDialectService::WALL] !== [] ? GroupActivityBuilder::wallAdd($group, $this->object) : null;

        if ($add !== null) {
            GroupFederationService::deliver($group, $add, $inboxes[GroupDialectService::WALL]);
        }
    }
}
