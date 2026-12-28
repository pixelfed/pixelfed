<?php

namespace App\Jobs\VideoPipeline;

use App\Jobs\MediaPipeline\MediaStoragePipeline;
use App\Models\Media;
use App\Services\Media\VideoCompat;
use App\Services\MediaService;
use App\Services\StatusService;
use App\Util\Media\Blurhash;
use App\Util\Media\Palette;
use FFMpeg;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class VideoThumbnail implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $media;

    public $timeout = 900;

    public $tries = 3;

    public $maxExceptions = 1;

    public $failOnTimeout = true;

    public $deleteWhenMissingModels = true;

    /**
     * The number of seconds after which the job's unique lock will be released.
     *
     * @var int
     */
    public $uniqueFor = 3600;

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return 'media:video-thumb:id-'.$this->media->id;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("media:video-thumb:id-{$this->media->id}"))->shared()->dontRelease()];
    }

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Media $media)
    {
        $this->media = $media;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $media = $this->media;
        if ($media->mime != 'video/mp4') {
            return;
        }

        if ((bool) config_cache('pixelfed.optimize_video')) {
            VideoCompat::apply($media);
        }

        $base = $media->media_path;
        $path = explode('/', $base);
        $name = last($path);

        // Thumbnail extraction is best-effort. A failure here must never abort the
        // job, otherwise handle() returns before the MediaStoragePipeline dispatch
        // below and the video is stranded on local disk with no cdn_url. A clip
        // shorter than a second also can't be seeked to 1s, so fall back to frame 0.
        try {
            $t = explode('.', $name);
            $t = $t[0].'_thumb.jpeg';
            $i = count($path) - 1;
            $path[$i] = $t;
            $save = implode('/', $path);

            $video = FFMpeg::open($base);
            $duration = $video->probe()->duration();
            $seconds = ($duration === null || $duration < 1) ? 0 : 1;
            $video->frame(at: $seconds)
                ->toDisk('local')
                ->save($save);

            $media->thumbnail_path = $save;
            $media->save();
        } catch (\Throwable $e) {
            // \Throwable, not \Exception: a memory_limit exhaustion surfaces as
            // \Error, and catching only \Exception here would let it strand the
            // video by skipping the storage dispatch below (pixelfed#2652).
            Log::warning('Video thumbnail generation failed', ['media_id' => $media->id, 'error' => $e->getMessage()]);
        }

        try {
            $pixels = Blurhash::pixelsFor($media);
            $media->blurhash = Blurhash::fromPixels($pixels) ?? Blurhash::DEFAULT_HASH;
            $media->palette = Palette::fromPixels($pixels);
            $media->save();
        } catch (\Throwable $e) {
            if (config('app.dev_log')) {
                Log::error('Video blurhash generation failed: '.$e->getMessage());
            }
        }

        if (config('media.hls.enabled')) {
            VideoHlsPipeline::dispatch($media)->onQueue('mmo');
        }

        if ($media->status_id) {
            Cache::forget('status:transformer:media:attachments:'.$media->status_id);
            MediaService::del($media->status_id);
            Cache::forget('status:thumb:nsfw0'.$media->status_id);
            Cache::forget('status:thumb:nsfw1'.$media->status_id);
            Cache::forget('pf:services:sh:id:'.$media->status_id);
            StatusService::del($media->status_id);
        }

        $media->processed_at = now();
        $media->save();

        MediaStoragePipeline::dispatch($media);
    }
}
