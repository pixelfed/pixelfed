<?php

namespace App\Jobs\LinkPreviewPipeline;

use App\Models\LinkPreview;
use App\Services\LinkPreviews\LinkPreviewService;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class FetchLinkPreview implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 60;

    public $maxExceptions = 1;

    public $uniqueFor = 900;

    public function __construct(
        public int $previewId,
        public ?int $profileId = null,
        public bool $private = true,
    ) {}

    public function uniqueId(): string
    {
        return 'link-preview:'.$this->previewId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    public function handle(LinkPreviewService $previews): void
    {
        $preview = LinkPreview::query()->find($this->previewId);

        if (! $preview || ! $previews->due($preview)) {
            return;
        }

        $lock = Cache::lock('pf:link-preview:host:'.$preview->host, 30);

        if (! $lock->get()) {
            $this->release(random_int(5, 20));

            return;
        }

        try {
            $wait = $previews->fetch($preview, $this->profileId, $this->private);
        } finally {
            $lock->release();
        }

        if ($wait !== null) {
            $this->release($wait);
        }
    }
}
