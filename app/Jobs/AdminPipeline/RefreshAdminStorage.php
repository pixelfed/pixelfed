<?php

namespace App\Jobs\AdminPipeline;

use App\Services\Admin\AdminOverviewService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class RefreshAdminStorage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 290;

    public function __construct()
    {
        $this->onQueue('low');
    }

    public function handle(): void
    {
        if (! AdminOverviewService::scanStorage()) {
            self::dispatch()->delay(now()->addSeconds(5));
        }
    }

    public function failed(?Throwable $exception): void
    {
        AdminOverviewService::storageFailed();
    }
}
