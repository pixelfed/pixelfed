<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Models\GroupPost;
use App\Services\Groups\GroupFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GroupPollTallyPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    const DELAY = 30;

    public $tries = 1;

    public $timeout = 60;

    public $uniqueFor = 60;

    public function __construct(
        public int $groupId,
        public int $postId,
    ) {
        $this->onQueue('groups');
    }

    public function uniqueId(): string
    {
        return (string) $this->postId;
    }

    public static function queueFor(GroupPost $post): void
    {
        if (! GroupFederationService::enabled() || $post->remote_url) {
            return;
        }

        self::dispatch((int) $post->group_id, (int) $post->id)->delay(now()->addSeconds(self::DELAY));
    }

    public function handle(): void
    {
        $group = Group::query()->find($this->groupId);
        $post = GroupPost::query()->where('group_id', $this->groupId)->find($this->postId);

        if (! $group || ! $post || $post->remote_url) {
            return;
        }

        GroupFederationService::postUpdated($group, $post);
    }
}
