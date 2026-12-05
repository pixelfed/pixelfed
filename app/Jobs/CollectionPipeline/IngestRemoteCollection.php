<?php

namespace App\Jobs\CollectionPipeline;

use App\Models\Collection;
use App\Services\RemoteCollectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class IngestRemoteCollection implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    public $uniqueFor = 300;

    public function __construct(public string $uri) {}

    public function uniqueId(): string
    {
        return hash('sha256', $this->uri);
    }

    public function handle(): void
    {
        RemoteCollectionService::sync($this->uri, Collection::query()->where('uri', $this->uri)->first());
    }
}
