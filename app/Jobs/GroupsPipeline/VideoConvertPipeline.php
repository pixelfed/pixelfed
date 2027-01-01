<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupVideoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class VideoConvertPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 900;

    public $tries = 1;

    public $failOnTimeout = true;

    public function __construct(
        protected int $postId,
        protected bool $created
    ) {}

    public function handle(): void
    {
        $this->finish(true);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning(sprintf('VideoConvertPipeline: group post %d was not converted [%s]', $this->postId, $e ? $e::class.': '.$e->getMessage() : 'unknown'));

        $this->finish(false);
    }

    protected function finish(bool $convert): void
    {
        $post = GroupPost::query()->find($this->postId);
        $group = $post ? Group::query()->find($post->group_id) : null;

        if (! $post || ! $group) {
            return;
        }

        $pending = GroupMedia::query()
            ->where('status_id', $post->id)
            ->where('is_comment', false)
            ->orderBy('order')
            ->get()
            ->filter(fn (GroupMedia $media) => GroupVideoService::pending($media));

        foreach ($pending as $media) {
            if ($convert) {
                GroupVideoService::convert($media);
            } else {
                GroupVideoService::settle($media);
            }

            ImageS3UploadPipeline::dispatchSync($media);
        }

        GroupMediaService::del($post->id);
        GroupApiService::forgetPost($group->id, $post->id);

        if ($this->created) {
            GroupFederationService::postCreated($group, $post);
        } else {
            GroupFederationService::postUpdated($group, $post);
        }
    }
}
