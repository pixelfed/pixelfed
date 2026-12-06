<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\GroupMedia;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupRemoteMediaService;
use App\Services\SecureMediaFetchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RemoteMediaCachePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public $tries = 2;

    public function __construct(protected int $mediaId) {}

    public function handle(): void
    {
        $media = GroupMedia::query()->find($this->mediaId);

        if (! $media || $media->local_user || $media->is_cached || ! GroupRemoteMediaService::caches() || ! is_string($media->url)) {
            return;
        }

        $max = (int) config_cache('pixelfed.max_photo_size') * 1000;
        $head = SecureMediaFetchService::head($media->url, $max);

        if (! is_array($head) || ! isset(self::TYPES[$head['mime']]) || $head['length'] >= $max) {
            return;
        }

        $data = SecureMediaFetchService::get($media->url, $max, $head['length'] ?: null);

        if (! is_string($data) || $data === '') {
            return;
        }

        $base = GroupMediaService::path($media->group_id, $media->profile_id, $media->status_id);
        $path = $base.'/'.Str::random(40).'.'.self::TYPES[$head['mime']];
        $disk = Storage::disk(config('filesystems.cloud'));

        if (! $disk->put($path, $data, 'public')) {
            return;
        }

        $media->media_path = $path;
        $media->cdn_url = $disk->url($path);
        $media->mime = $head['mime'];
        $media->size = strlen($data);
        $media->is_cached = 1;
        $media->save();

        if ($media->is_comment) {
            GroupMediaService::delComment((int) $media->status_id);
        } else {
            GroupMediaService::del($media->status_id);
            GroupApiService::forgetPost($media->group_id, $media->status_id);
        }
    }
}
