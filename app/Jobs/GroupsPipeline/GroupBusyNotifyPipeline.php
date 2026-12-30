<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupPost;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupBusyNotifyPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 1;

    public function __construct(protected int $postId, protected int $comments, protected int $minutes) {}

    public function handle(): void
    {
        $post = GroupPost::query()->find($this->postId);

        if (! $post) {
            return;
        }

        GroupNotificationService::busyFanOut($post, $this->comments, $this->minutes);
    }
}
