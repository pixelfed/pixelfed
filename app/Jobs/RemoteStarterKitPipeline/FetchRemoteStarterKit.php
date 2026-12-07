<?php

namespace App\Jobs\RemoteStarterKitPipeline;

use App\Services\RemoteStarterKitService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class FetchRemoteStarterKit implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    public $uniqueFor = 600;

    public function __construct(public string $url) {}

    public function uniqueId(): string
    {
        return hash('sha256', $this->url);
    }

    public function handle(): void
    {
        if (! RemoteStarterKitService::enabled()) {
            return;
        }

        $kit = RemoteStarterKitService::find($this->url);

        if ($kit && ! RemoteStarterKitService::stale($kit)) {
            return;
        }

        RemoteStarterKitService::sync($this->url, $kit, ! $kit);
    }
}
