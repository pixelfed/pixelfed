<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupMedia;
use App\Services\Groups\GroupImageCopyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RemoteMediaCachePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 2;

    public function __construct(protected int $mediaId) {}

    public function handle(): void
    {
        $groupId = GroupMedia::query()->whereKey($this->mediaId)->where('local_user', false)->value('group_id');

        if ($groupId) {
            GroupImageCopyService::copy('photo', (int) $groupId, $this->mediaId);
        }
    }
}
