<?php

namespace App\Jobs\QuotePipeline;

use App\Models\QuotePost;
use App\Services\QuotePostService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ResolveQuotePipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 60;

    public $tries = 2;

    public $uniqueFor = 120;

    public function __construct(public int $quoteId) {}

    public function uniqueId(): string
    {
        return 'quote-resolve:'.$this->quoteId;
    }

    public function handle(): void
    {
        $quote = QuotePost::query()->find($this->quoteId);

        if ($quote) {
            QuotePostService::resolve($quote);
        }
    }
}
