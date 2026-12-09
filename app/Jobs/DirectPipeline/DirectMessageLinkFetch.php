<?php

namespace App\Jobs\DirectPipeline;

use App\Models\DmMessage;
use App\Services\DirectMessageLinkService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DirectMessageLinkFetch implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 120;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(public int|string $messageId) {}

    public function uniqueId(): string
    {
        return 'dm-link-fetch:'.$this->messageId;
    }

    public function handle(DirectMessageLinkService $links): void
    {
        $message = DmMessage::query()->find($this->messageId);

        if ($message) {
            $links->queue($message);
        }
    }
}
