<?php

namespace App\Jobs\Federation;

use App\Models\GatedComment;
use App\Services\Federation\GatedFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RelayGatedComment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public function __construct(public int $gatedCommentId) {}

    public function handle(): void
    {
        $gated = GatedComment::query()->find($this->gatedCommentId);

        if ($gated && $gated->isAdmitted()) {
            GatedFederationService::relayAdd($gated);
        }
    }
}
