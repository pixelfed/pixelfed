<?php

namespace App\Jobs\CustomEmojiPipeline;

use App\Services\CustomEmojiStorageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class DeleteCustomEmojiFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 3;

    public $timeout = 60;

    public function __construct(public string $disk, public string $mediaPath) {}

    public function handle(): void
    {
        CustomEmojiStorageService::deleteIfUnused($this->disk, $this->mediaPath);
    }
}
