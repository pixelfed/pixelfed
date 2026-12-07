<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupPost;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupPinNotifyPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 1;

    public function __construct(protected int $postId, protected int $actorId, protected int $after = 0) {}

    public function handle(): void
    {
        $post = GroupPost::query()->find($this->postId);

        if (! $post) {
            return;
        }

        $next = GroupNotificationService::pinFanOut($post, $this->actorId, $this->after);

        if ($next !== null) {
            self::dispatch($this->postId, $this->actorId, $next)->onQueue('groups');
        }
    }
}
