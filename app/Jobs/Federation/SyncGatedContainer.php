<?php

namespace App\Jobs\Federation;

use App\Models\GatedConversation;
use App\Services\Federation\GatedRemoteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SyncGatedContainer implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 120;

    public $tries = 3;

    public $backoff = [30, 120];

    public $uniqueFor = 600;

    public function __construct(public int $conversationId) {}

    public function uniqueId(): string
    {
        return (string) $this->conversationId;
    }

    public function handle(): void
    {
        $conversation = GatedConversation::query()->whereNotNull('container_url')->find($this->conversationId);

        if ($conversation) {
            GatedRemoteService::sync($conversation);
        }
    }
}
