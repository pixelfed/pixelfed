<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupComment;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupThreadNotifyPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 1;

    /**
     * @param  array<int, int>  $skip
     */
    public function __construct(protected int $commentId, protected array $skip = []) {}

    public function handle(): void
    {
        $comment = GroupComment::query()->find($this->commentId);

        if (! $comment) {
            return;
        }

        GroupNotificationService::threadFanOut($comment, $this->skip);
    }
}
