<?php

namespace App\Jobs\VideoPipeline;

use App\Models\Media;
use App\Services\MediaService;
use App\Services\ResilientMediaStorageService;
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
use Illuminate\Support\Facades\Storage;

class VideoThumbnailToCloudPipeline implements ShouldBeUniqueUntilProcessing, ShouldQueue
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
        return 'media:video-thumb-to-cloud:id-'.$this->media->id;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("media:video-thumb-to-cloud:id-{$this->media->id}"))->shared()->dontRelease()];
    }

    /**
     * Create a new job instance.
     */
    public function __construct(Media $media)
    {
        $this->media = $media;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ((bool) config_cache('pixelfed.cloud_storage') === false) {
            return;
        }

        $media = $this->media;

        if ($media->mime != 'video/mp4') {
            return;
        }

        if ($media->profile_id === null || $media->status_id === null) {
            return;
        }

        if ($media->thumbnail_url) {
            return;
        }

        $base = $media->media_path;
        $path = explode('/', $base);
        $name = last($path);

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

            if (! $save) {
                return;
            }

            $media->thumbnail_path = $save;
            $p = explode('/', $media->media_path);
            array_pop($p);
            $pt = explode('/', $save);
            $thumbname = array_pop($pt);
            $storagePath = implode('/', $p);
            $thumb = storage_path('app/'.$save);
            $thumbUrl = ResilientMediaStorageService::store($storagePath, $thumb, $thumbname);
            $media->thumbnail_url = $thumbUrl;
            $media->save();

            $pixels = Blurhash::pixelsFor($media);
            $media->blurhash = Blurhash::fromPixels($pixels) ?? Blurhash::DEFAULT_HASH;
            $media->palette = Palette::fromPixels($pixels);
            $media->save();

            if (str_starts_with($save, 'public/m/_v2/') && str_ends_with($save, '.jpeg')) {
                Storage::delete($save);
            }

            if (str_starts_with($media->media_path, 'public/m/_v2/') && str_ends_with($media->media_path, '.mp4')) {
                Storage::disk('local')->delete($media->media_path);
            }
        } catch (\Throwable $e) {
            if (config('app.dev_log')) {
                Log::error('Video thumbnail (cloud) generation failed: '.$e->getMessage());
            }
        }

        if ($media->status_id) {
            Cache::forget('status:transformer:media:attachments:'.$media->status_id);
            MediaService::del($media->status_id);
            Cache::forget('status:thumb:nsfw0'.$media->status_id);
            Cache::forget('status:thumb:nsfw1'.$media->status_id);
            Cache::forget('pf:services:sh:id:'.$media->status_id);
            StatusService::del($media->status_id);
        }
    }
}
