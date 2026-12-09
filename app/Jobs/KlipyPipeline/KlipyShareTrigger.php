<?php

namespace App\Jobs\KlipyPipeline;

use App\Services\Klipy\KlipyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class KlipyShareTrigger implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public string $type,
        public string $slug,
        public string $customerId,
    ) {}

    public function handle(): void
    {
        KlipyService::share($this->type, $this->slug, $this->customerId);
    }
}
