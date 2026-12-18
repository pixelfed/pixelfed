<?php

namespace App\Jobs\ProfilePipeline;

use App\Services\Account\AccountStatService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class RecountPostCounts implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    const QUEUE = 'recount';

    const LAST_BATCH_KEY = 'pf:recount:posts:last-batch';

    const TOTALS_KEY = 'pf:recount:posts:totals:';

    const TOTALS_TTL_DAYS = 30;

    public $tries = 3;

    public $backoff = [10, 60];

    public function __construct(
        public int $firstId,
        public int $lastId,
        public bool $dryRun = false,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function handle(): void
    {
        $batch = $this->batch();

        if ($batch?->cancelled()) {
            return;
        }

        $result = AccountStatService::refreshLocalStatusCounts($this->firstId, $this->lastId, $this->dryRun);

        if (! $batch) {
            return;
        }

        foreach ($result as $metric => $value) {
            $key = self::TOTALS_KEY.$batch->id.':'.$metric;
            Cache::add($key, 0, now()->addDays(self::TOTALS_TTL_DAYS));
            Cache::increment($key, $value);
        }
    }

    public static function totals(string $batchId): array
    {
        return [
            'scanned' => (int) Cache::get(self::TOTALS_KEY.$batchId.':scanned', 0),
            'changed' => (int) Cache::get(self::TOTALS_KEY.$batchId.':changed', 0),
        ];
    }
}
