<?php

namespace App\Services\Groups;

use App\Models\GroupMedia;
use App\Services\Media\GifVideo;
use App\Services\Media\ImageProcessor;
use App\Support\MemoryLimit;
use App\Util\Media\Blurhash;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GroupGifService
{
    public static function isGifv(GroupMedia $media): bool
    {
        return is_array($media->metadata) && is_array($media->metadata['gif'] ?? null);
    }

    /**
     * @return array{poster: string, shared: string, shared_url: string, shared_mime: string}|null
     */
    public static function details(GroupMedia $media): ?array
    {
        return self::isGifv($media) ? $media->metadata['gif'] : null;
    }

    /**
     * @return list<string>
     */
    public static function files(GroupMedia $media): array
    {
        $gif = self::details($media);

        if ($gif === null) {
            return [];
        }

        return array_values(array_unique(array_filter([$gif['poster'] ?? null, $gif['shared'] ?? null], 'is_string')));
    }

    public static function process(GroupMedia $media): void
    {
        $local = Storage::path($media->media_path);

        if (! is_file($local)) {
            return;
        }

        MemoryLimit::raise(config('pixelfed.memory_limit', '1024M'));

        $clip = GifVideo::animated($local) ? GifVideo::convert($local) : null;

        if ($clip === null) {
            self::keep($media, $local);

            return;
        }

        try {
            $processor = ImageProcessor::make();
            $poster = $clip['poster'] !== null ? $processor->posterFromBinary($clip['poster']) : $processor->poster($local);
        } catch (Throwable $e) {
            Log::warning(sprintf('GroupGifService: no poster for group media %s, keeping the GIF [%s]: %s', $media->id, $e::class, $e->getMessage()));
            self::keep($media, $local);

            return;
        }

        $original = $media->media_path;
        $dir = pathinfo($original, PATHINFO_DIRNAME);
        $name = pathinfo($original, PATHINFO_FILENAME);
        $video = "{$dir}/{$name}.mp4";
        $still = "{$dir}/{$name}_thumb.webp";
        $webp = GifVideo::webp($local);
        $shared = $webp !== null ? "{$dir}/{$name}.webp" : $original;
        $cloud = (bool) config_cache('pixelfed.cloud_storage');

        Storage::put($video, $clip['video'], 'public');

        $stillUrl = self::publish($still, $poster->thumbnail, $cloud);
        $sharedUrl = $webp !== null || $cloud
            ? self::publish($shared, $webp ?? (string) file_get_contents($local), $cloud)
            : Storage::url($shared);

        if ($webp !== null || $cloud) {
            Storage::delete($original);
        }

        $media->media_path = $video;
        $media->mime = 'video/mp4';
        $media->size = strlen($clip['video']);
        $media->width = $poster->width;
        $media->height = $poster->height;
        $media->blurhash = $poster->blurhash ?? Blurhash::DEFAULT_HASH;
        $media->thumbnail_url = $stillUrl;
        $media->metadata = array_merge(is_array($media->metadata) ? $media->metadata : [], [
            'gif' => [
                'poster' => $still,
                'shared' => $shared,
                'shared_url' => $sharedUrl,
                'shared_mime' => $webp !== null ? 'image/webp' : 'image/gif',
            ],
        ]);
        $media->save();
    }

    public static function purge(GroupMedia $media): void
    {
        self::delete($media, false);

        if ((bool) config_cache('pixelfed.cloud_storage')) {
            self::delete($media, true);
        }
    }

    protected static function delete(GroupMedia $media, bool $cloud): void
    {
        /** @var FilesystemAdapter $disk */
        $disk = $cloud ? Storage::disk(config('filesystems.cloud')) : Storage::disk();

        foreach (self::files($media) as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    protected static function keep(GroupMedia $media, string $local): void
    {
        $size = @getimagesize($local);

        if ($size) {
            $media->width = $size[0];
            $media->height = $size[1];
            $media->save();
        }
    }

    protected static function publish(string $path, string $bytes, bool $cloud): string
    {
        /** @var FilesystemAdapter $disk */
        $disk = $cloud ? Storage::disk(config('filesystems.cloud')) : Storage::disk();
        $disk->put($path, $bytes, 'public');

        return $disk->url($path);
    }
}
