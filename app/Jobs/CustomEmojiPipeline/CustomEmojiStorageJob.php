<?php

namespace App\Jobs\CustomEmojiPipeline;

use App\Services\CustomEmojiMaintenanceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class CustomEmojiStorageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public function __construct(public string $runId) {}

    public function handle(): void
    {
        if (CustomEmojiMaintenanceService::step($this->runId)) {
            self::dispatch($this->runId);
        }
    }

    public function failed(?\Throwable $e): void
    {
        CustomEmojiMaintenanceService::fail($this->runId);
    }
}
