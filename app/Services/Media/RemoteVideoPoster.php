<?php

namespace App\Services\Media;

use App\Jobs\MediaPipeline\RemoteVideoPosterPipeline;
use App\Models\Media;
use App\Services\MediaPathService;
use App\Services\MediaService;
use App\Services\SecureMediaFetchService;
use App\Services\StatusService;
use App\Support\MemoryLimit;
use App\Util\ActivityPub\Helpers;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RemoteVideoPoster
{
    public const int AS_IS_BYTES = 1_000_000;

    public const int AS_IS_SIZE = 1920;

    public const int POSTER_BYTES = 10_000_000;

    public const int VIDEO_HEAD_BYTES = 4_000_000;

    public const int VIDEO_TAIL_BYTES = 4_000_000;

    public const int VIDEO_MAX_BYTES = 2_000_000_000;

    public const int RETRY_SECONDS = 86400;

    public const array AS_IS_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function posterUrl(array $attachment, array $object = [], bool $only = false): ?string
    {
        foreach ([$attachment['icon'] ?? null, $attachment['preview'] ?? null, $only ? ($object['preview'] ?? null) : null] as $candidate) {
            $url = self::imageUrl($candidate);

            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    public static function posterFor(array $object, string $videoUrl): ?string
    {
        $attachments = Helpers::getAttachments($object);
        $videos = array_values(array_filter($attachments, fn ($item) => is_array($item) && self::isVideo($item)));

        foreach ($videos as $attachment) {
            if (($attachment['url'] ?? null) === $videoUrl) {
                return self::posterUrl($attachment, $object, count($videos) === 1);
            }
        }

        return null;
    }

    public static function isVideo(array $attachment): bool
    {
        return is_string($attachment['mediaType'] ?? null) && str_starts_with(strtolower($attachment['mediaType']), 'video/');
    }

    public static function lookup(Media $media): ?string
    {
        $status = $media->status;
        $uri = $status?->object_url ?: $status?->uri;

        if (! is_string($uri) || ! is_string($media->remote_url)) {
            return null;
        }

        $object = Helpers::fetchFromUrl($uri);

        return is_array($object) ? self::posterFor($object, $media->remote_url) : null;
    }

    public static function missingPosterUrl(): string
    {
        return url(Storage::url('public/no-preview.png'));
    }

    public static function retryMissing(array $status): void
    {
        if (($status['local'] ?? true) !== false || ! is_array($status['media_attachments'] ?? null)) {
            return;
        }

        foreach ($status['media_attachments'] as $attachment) {
            if (! is_array($attachment) || ($attachment['type'] ?? null) !== 'video' || ! empty($attachment['remote_url']) || ! is_numeric($attachment['id'] ?? null)) {
                continue;
            }

            if (($attachment['preview_url'] ?? null) !== self::missingPosterUrl()) {
                continue;
            }

            if (! Cache::add('remote-video-poster:retry:'.$attachment['id'], 1, self::RETRY_SECONDS)) {
                continue;
            }

            $media = Media::query()->find($attachment['id']);

            if ($media instanceof Media && $media->remote_media && $media->thumbnail_path === null) {
                RemoteVideoPosterPipeline::dispatch($media, lookup: true);
            }
        }
    }

    public static function store(Media $media, ?string $poster): bool
    {
        MemoryLimit::raise(config('pixelfed.memory_limit', '1024M'));

        $saved = $poster !== null && self::attempt($media, fn () => self::fromPoster($media, $poster));

        if (! $saved) {
            $saved = self::attempt($media, fn () => self::fromVideo($media));
        }

        $media->processed_at = now();
        $media->save();

        if ($saved && $media->status_id) {
            MediaService::del($media->status_id);
            Cache::forget('status:thumb:'.$media->status_id);
            StatusService::del($media->status_id);
        }

        return $saved;
    }

    /**
     * @param  callable(): bool  $step
     */
    protected static function attempt(Media $media, callable $step): bool
    {
        try {
            return $step();
        } catch (Throwable $e) {
            Log::warning(sprintf('RemoteVideoPoster: media %s [%s]: %s', $media->id, $e::class, $e->getMessage()));

            return false;
        }
    }

    protected static function fromPoster(Media $media, string $url): bool
    {
        $bytes = SecureMediaFetchService::get($url, self::POSTER_BYTES);

        if (! is_string($bytes)) {
            return false;
        }

        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || $info[0] < 1 || $info[1] < 1) {
            return false;
        }

        $extension = self::AS_IS_TYPES[$info['mime']] ?? null;

        if ($extension === null || strlen($bytes) > self::AS_IS_BYTES || $info[0] > self::AS_IS_SIZE || $info[1] > self::AS_IS_SIZE) {
            return self::save($media, ImageProcessor::make()->posterFromBinary($bytes), false);
        }

        $image = ImageDriverManager::createImageManager()->decodeBinary($bytes);

        self::put($media, $bytes, $extension);

        if (! $media->blurhash) {
            $media->blurhash = Blurhash::fromImage($image);
        }

        return true;
    }

    protected static function fromVideo(Media $media): bool
    {
        $url = $media->remote_url;

        if (! is_string($url)) {
            return false;
        }

        $head = SecureMediaFetchService::range($url, 0, self::VIDEO_HEAD_BYTES - 1);

        if ($head === false || $head['start'] !== 0 || $head['body'] === '') {
            return false;
        }

        $length = strlen($head['body']);
        $total = $head['total'];
        $source = tempnam(sys_get_temp_dir(), 'pf_rv_');

        if ($source === false) {
            return false;
        }

        try {
            file_put_contents($source, $head['body']);

            if ($total !== null && $total <= $length) {
                $frame = VideoFrame::grab($source);
            } else {
                $frame = VideoFrame::grab($source, $length);

                if ($frame === null && $total !== null && self::addTail($source, $url, $length, $total)) {
                    $frame = VideoFrame::grab($source, $length);
                }
            }
        } finally {
            unlink($source);
        }

        if ($frame === null) {
            return false;
        }

        return self::save($media, ImageProcessor::make()->posterFromBinary($frame), true);
    }

    protected static function addTail(string $source, string $url, int $head, int $total): bool
    {
        if ($total > self::VIDEO_MAX_BYTES) {
            return false;
        }

        $start = max($head, $total - self::VIDEO_TAIL_BYTES);
        $tail = SecureMediaFetchService::range($url, $start, $total - 1);

        if ($tail === false || $tail['start'] !== $start || $tail['total'] !== $total || strlen($tail['body']) !== $total - $start) {
            return false;
        }

        $handle = fopen($source, 'r+b');

        if ($handle === false) {
            return false;
        }

        try {
            return fseek($handle, $start) === 0 && fwrite($handle, $tail['body']) === strlen($tail['body']);
        } finally {
            fclose($handle);
        }
    }

    protected static function save(Media $media, ProcessedImage $processed, bool $frame): bool
    {
        self::put($media, $processed->thumbnail, $processed->extension);

        if (! $media->blurhash) {
            $media->blurhash = $processed->blurhash;
        }

        if ($frame && (! $media->width || ! $media->height)) {
            $media->width = $processed->width;
            $media->height = $processed->height;
            $media->orientation = $processed->orientation;
        }

        return true;
    }

    protected static function put(Media $media, string $bytes, string $extension): void
    {
        $disk = (bool) config_cache('pixelfed.cloud_storage')
            ? (string) config('filesystems.cloud')
            : (string) config('filesystems.default');
        $base = $media->profile ? MediaPathService::get($media->profile) : 'public/m/_v2/remote/'.$media->id;
        $path = $base.'/poster.'.$extension;
        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);

        if (! $storage->put($path, $bytes, 'public')) {
            throw new \RuntimeException("Could not write {$path} to the {$disk} disk");
        }

        $media->thumbnail_path = $path;
        $media->thumbnail_url = $disk === 'local' ? url($storage->url($path)) : $storage->url($path);
    }

    protected static function imageUrl(mixed $value, int $depth = 0): ?string
    {
        if ($value === null || $depth > 3) {
            return null;
        }

        if (is_string($value)) {
            return str_starts_with($value, 'https://') && strlen($value) <= 2000 && filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
        }

        if (! is_array($value)) {
            return null;
        }

        if (array_is_list($value)) {
            foreach ($value as $item) {
                $url = self::imageUrl($item, $depth + 1);

                if ($url !== null) {
                    return $url;
                }
            }

            return null;
        }

        $mediaType = $value['mediaType'] ?? null;
        $type = $value['type'] ?? null;

        if (is_string($mediaType) && ! str_starts_with(strtolower($mediaType), 'image/')) {
            return null;
        }

        if (is_string($type) && ! in_array($type, ['Image', 'Link', 'Document'], true)) {
            return null;
        }

        return self::imageUrl($value['url'] ?? $value['href'] ?? null, $depth + 1);
    }
}
