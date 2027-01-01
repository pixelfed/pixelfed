<?php

namespace App\Jobs\YearReviewPipeline;

use App\Models\YearReview;
use App\Services\YearReview\YearReviewBuilder;
use App\Services\YearReview\YearReviewService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuildYearReview implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const string QUEUE = 'recap';

    public $timeout = 120;

    public $tries = 2;

    public $backoff = 5;

    public $failOnTimeout = false;

    public $uniqueFor = 600;

    public function __construct(public int $reviewId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return (string) $this->reviewId;
    }

    public function handle(): void
    {
        $review = YearReview::query()->find($this->reviewId);

        if (! $review || ! YearReviewService::enabled()) {
            return;
        }

        if ($review->isRunning()) {
            $review->update(['state' => YearReview::STATE_BUILDING, 'progress' => 1]);
        }

        $payload = (new YearReviewBuilder($review))->build();

        $review->update([
            'state' => YearReviewService::stateFor($payload),
            'progress' => 100,
            'version' => YearReviewBuilder::VERSION,
            'payload' => $payload,
            'built_at' => now(),
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error(sprintf('BuildYearReview: %s failed: %s', $this->reviewId, $e?->getMessage() ?? 'unknown'));

        $review = YearReview::query()->find($this->reviewId);

        $review?->update([
            'state' => YearReviewService::stateFor($review->payload),
            'progress' => 0,
        ]);
    }
}
