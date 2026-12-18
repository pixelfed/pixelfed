<?php

namespace App\Jobs\StatusPipeline;

use App\Models\Status;
use App\Services\Federation\StatusFederationGate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class StatusFederationWaitPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const DELAYS = [2, 3, 5, 10, 15, 30, 60];

    public $timeout = 30;

    public $tries = 1;

    public function __construct(
        protected int $statusId,
        protected int $startedAt,
        protected int $check = 0,
    ) {}

    public static function delayFor(int $check): int
    {
        return self::DELAYS[min($check, count(self::DELAYS) - 1)];
    }

    public function statusId(): int
    {
        return $this->statusId;
    }

    public function check(): int
    {
        return $this->check;
    }

    public function handle(): void
    {
        if (StatusFederationGate::sent($this->statusId)) {
            return;
        }

        $status = Status::query()->find($this->statusId);

        if (! $status) {
            return;
        }

        if (StatusFederationGate::ready($this->statusId)) {
            StatusFederationGate::release($status);

            return;
        }

        if (now()->timestamp - $this->startedAt >= StatusFederationGate::MAX_WAIT_SECONDS) {
            StatusFederationGate::release($status, true);

            return;
        }

        self::dispatch($this->statusId, $this->startedAt, $this->check + 1)
            ->onQueue($this->queue)
            ->delay(now()->addSeconds(self::delayFor($this->check + 1)));
    }
}
