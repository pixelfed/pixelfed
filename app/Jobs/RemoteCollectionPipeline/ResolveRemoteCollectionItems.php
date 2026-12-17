<?php

namespace App\Jobs\RemoteCollectionPipeline;

use App\Models\Collection;
use App\Services\RemoteCollectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ResolveRemoteCollectionItems implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public $uniqueFor = 600;

    public function __construct(public int $collectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->collectionId;
    }

    public function handle(): void
    {
        $collection = Collection::query()->find($this->collectionId);

        if (! $collection || ! $collection->isRemote()) {
            return;
        }

        if (RemoteCollectionService::resolveBatch($collection) > 0) {
            self::dispatch($this->collectionId)->delay(now()->addSeconds(2));
        }
    }
}
