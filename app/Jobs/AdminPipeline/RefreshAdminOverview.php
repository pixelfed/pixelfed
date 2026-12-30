<?php

namespace App\Jobs\AdminPipeline;

use App\Services\Admin\AdminOverviewService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class RefreshAdminOverview implements ShouldQueue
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
        AdminOverviewService::buildSections();
    }

    public function failed(?Throwable $exception): void
    {
        AdminOverviewService::refreshFailed();
    }
}
