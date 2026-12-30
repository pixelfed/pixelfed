<?php

namespace App\Jobs\RemoteStarterKitPipeline;

use App\Models\StarterKit;
use App\Services\RemoteStarterKitService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RefreshRemoteStarterKit implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    public $uniqueFor = 600;

    public function __construct(public int $kitId) {}

    public function uniqueId(): string
    {
        return (string) $this->kitId;
    }

    public function handle(): void
    {
        $kit = StarterKit::query()->with('profile')->find($this->kitId);

        if (! $kit || ! $kit->isRemote() || ! RemoteStarterKitService::enabled()) {
            return;
        }

        RemoteStarterKitService::refresh($kit);
    }
}
