<?php

namespace App\Jobs\RemoteStarterKitPipeline;

use App\Models\StarterKit;
use App\Services\RemoteStarterKitService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ResolveRemoteStarterKitItems implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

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

        if (RemoteStarterKitService::resolveBatch($kit) > 0) {
            self::dispatch($this->kitId)->delay(now()->addSeconds(2));
        }
    }
}
