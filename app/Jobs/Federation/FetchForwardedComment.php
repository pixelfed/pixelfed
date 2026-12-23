<?php

namespace App\Jobs\Federation;

use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class FetchForwardedComment implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 120;

    public $tries = 3;

    public $maxExceptions = 1;

    public $uniqueFor = 3600;

    public function __construct(public string $id) {}

    public function uniqueId(): string
    {
        return hash('sha256', $this->id);
    }

    public function handle(): void
    {
        if (Helpers::statusFirstOrFetch($this->id) || ! Helpers::fetchFailedTransiently($this->id)) {
            return;
        }

        if ($this->attempts() < $this->tries) {
            $this->release(900);
        }
    }
}
