<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Services\Groups\GroupContentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RemoveMemberContentPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 900;

    public function __construct(protected int $groupId, protected int $profileId, protected int $actorId) {}

    public function handle(): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group) {
            return;
        }

        GroupPost::query()
            ->where('group_id', $group->id)
            ->where('profile_id', $this->profileId)
            ->orderBy('id')
            ->chunkById(100, function ($posts) use ($group) {
                foreach ($posts as $post) {
                    /** @var GroupPost $post */
                    GroupContentService::deletePost($group, $post, $this->actorId, null, false);
                }
            });

        GroupComment::query()
            ->where('group_id', $group->id)
            ->where('profile_id', $this->profileId)
            ->orderBy('id')
            ->chunkById(100, function ($comments) use ($group) {
                foreach ($comments as $comment) {
                    /** @var GroupComment $comment */
                    if (GroupComment::query()->whereKey($comment->id)->exists()) {
                        GroupContentService::deleteComment($group, $comment, $this->actorId, null, false);
                    }
                }
            });
    }
}
