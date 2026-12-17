<?php

namespace App\Jobs\StatusPipeline;

use App\Models\Status;
use App\Services\Federation\ReplyBackfillCrawler;
use App\Services\Federation\ReplyBackfillService;
use App\Services\StatusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ReplyBackfillPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 300;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(protected int $rootId) {}

    public function uniqueId(): string
    {
        return (string) $this->rootId;
    }

    public function rootId(): int
    {
        return $this->rootId;
    }

    public function handle(): void
    {
        $found = 0;

        try {
            $root = Status::query()->find($this->rootId);

            if ($root && ReplyBackfillService::enabled() && ReplyBackfillService::eligible($root)) {
                $found = (new ReplyBackfillCrawler($root))->run();
            }
        } finally {
            ReplyBackfillService::finish($this->rootId, $found);

            if ($found > 0) {
                StatusService::del($this->rootId);
            }
        }
    }

    public function failed(?\Throwable $e): void
    {
        ReplyBackfillService::finish($this->rootId, 0);
    }
}
