<?php

namespace App\Jobs\CollectionPipeline;

use App\Models\Collection;
use App\Services\CollectionFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class DeliverCollectionUpdate implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $uniqueFor = 120;

    public function __construct(public int $collectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->collectionId;
    }

    public function handle(): void
    {
        $collection = Collection::query()->find($this->collectionId);

        if ($collection) {
            CollectionFederationService::deliverUpdate($collection);
        }
    }
}
