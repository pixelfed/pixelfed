<?php

namespace App\Services;

use App\Jobs\CustomEmojiPipeline\DeleteCustomEmojiFile;
use App\Models\CustomEmoji;
use App\Util\Media\ImageDriverManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\GifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Throwable;

class CustomEmojiStorageService
{
    public const MIMES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public const SHRINK_SIZES = [64, 128, 256, 512];

    public const LIMITS = [64000, 128000, 256000, 512000, 1000000, 2000000, 5000000];

    public const DEFAULT_LIMIT = 256000;

    public const DEFAULT_SHRINK_SIZE = 128;

    public const GRACE_HOURS = 24;

    public const MAX_FRAMES = 300;

    public const MAX_PIXELS = 50000000;

    public const WEBP_QUALITY = 90;

    public static function ceiling(): int
    {
        return max(1000, (int) config('federation.custom_emoji.max_size'));
    }

    public static function limit(): int
    {
        $value = (int) config_cache('federation.custom_emoji.limit');

        return min(self::ceiling(), $value > 0 ? $value : self::DEFAULT_LIMIT);
    }

    public static function intake(): int
    {
        return max(self::ceiling(), max(1, (int) config_cache('pixelfed.max_photo_size')) * 1000);
    }

    /**
     * @return array<int, int>
     */
    public static function limitOptions(): array
    {
        $ceiling = self::ceiling();
        $options = array_values(array_filter(self::LIMITS, fn (int $value) => $value <= $ceiling));

        if (! in_array($ceiling, $options, true)) {
            $options[] = $ceiling;
        }

        return $options;
    }

    public static function shrinkUploads(): bool
    {
        return self::flag('federation.custom_emoji.shrink');
    }

    public static function shrinkRemote(): bool
    {
        return self::flag('federation.custom_emoji.shrink_remote');
    }

    public static function webpLocal(): bool
    {
        $value = config_cache('federation.custom_emoji.webp_local');

        return $value !== null && $value !== '' && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function shrinkSize(): int
    {
        $value = (int) config_cache('federation.custom_emoji.shrink_size');

        return in_array($value, self::SHRINK_SIZES, true) ? $value : self::DEFAULT_SHRINK_SIZE;
    }

    /**
     * @return array{limit: int, ceiling: int, intake: int, limits: array<int, int>, shrink: bool, shrink_remote: bool, shrink_size: int, sizes: array<int, int>, webp_local: bool}
     */
    public static function settings(): array
    {
        return [
            'limit' => self::limit(),
            'ceiling' => self::ceiling(),
            'intake' => self::intake(),
            'limits' => self::limitOptions(),
            'shrink' => self::shrinkUploads(),
            'shrink_remote' => self::shrinkRemote(),
            'shrink_size' => self::shrinkSize(),
            'sizes' => self::SHRINK_SIZES,
            'webp_local' => self::webpLocal(),
        ];
    }

    public static function cloudReady(): bool
    {
        return (bool) config_cache('pixelfed.cloud_storage');
    }

    public static function localDisk(): string
    {
        return (string) config('filesystems.default');
    }

    public static function cloudDisk(): string
    {
        return (string) config('filesystems.cloud');
    }

    public static function targetDisk(): string
    {
        return self::cloudReady() ? self::cloudDisk() : self::localDisk();
    }

    public static function diskName(?string $disk): string
    {
        return $disk === null || $disk === '' ? self::localDisk() : $disk;
    }

    public static function isCloud(?string $disk): bool
    {
        return self::diskName($disk) !== self::localDisk();
    }

    public static function disk(?string $disk): Filesystem
    {
        return Storage::disk(self::diskName($disk));
    }

    public static function url(?string $disk, ?string $mediaPath): ?string
    {
        if (! $mediaPath) {
            return null;
        }

        if (! self::isCloud($disk)) {
            return url('storage/'.$mediaPath);
        }

        try {
            return self::disk($disk)->url('public/'.$mediaPath);
        } catch (Throwable) {
            return null;
        }
    }

    public static function emojiUrl(CustomEmoji $emoji): ?string
    {
        return self::url($emoji->disk, $emoji->media_path);
    }

    public static function read(?string $disk, ?string $mediaPath): ?string
    {
        if (! $mediaPath) {
            return null;
        }

        try {
            $body = self::disk($disk)->get('public/'.$mediaPath);
        } catch (Throwable) {
            return null;
        }

        return is_string($body) && $body !== '' ? $body : null;
    }

    public static function exists(?string $disk, ?string $mediaPath): bool
    {
        if (! $mediaPath) {
            return false;
        }

        try {
            return self::disk($disk)->exists('public/'.$mediaPath);
        } catch (Throwable) {
            return false;
        }
    }

    public static function mime(string $bytes): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';

        return isset(self::MIMES[$mime]) ? $mime : null;
    }

    /**
     * @return array{bytes: string, mime: string, ext: string, width: int, height: int, original_size: int|null, hash: string}|string
     */
    public static function prepare(string $bytes, bool $shrink, ?int $size = null, bool $webp = false): array|string
    {
        if ($bytes === '') {
            return 'The image is empty.';
        }

        $mime = self::mime($bytes);

        if (! $mime) {
            return 'Use a PNG, JPG, GIF or WebP image.';
        }

        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            return 'This image could not be read.';
        }

        $width = (int) $info[0];
        $height = (int) $info[1];

        $webp = $webp && $mime !== 'image/webp';

        if (! $shrink && ! $webp) {
            return self::result($bytes, $mime, $width, $height, null);
        }

        if ($width * $height > self::MAX_PIXELS) {
            return 'This image has too many pixels to shrink.';
        }

        $size = $size ?? self::shrinkSize();

        try {
            $image = ImageDriverManager::createImageManager(['decodeAnimation' => true, 'autoOrientation' => true, 'strip' => true])->decodeBinary($bytes);

            if (count($image) > self::MAX_FRAMES) {
                return 'This animation has too many frames to shrink.';
            }

            if ($shrink) {
                $image = $image->scaleDown($size, $size);
            }

            $target = $webp && ! ($image->isAnimated() && $image->driver() instanceof GdDriver) ? 'image/webp' : $mime;
            $quality = (int) config_cache('pixelfed.image_quality');
            $quality = $quality >= 1 && $quality <= 100 ? $quality : 80;

            $encoded = $image->encode(match ($target) {
                'image/png' => new PngEncoder(strip: true),
                'image/gif' => new GifEncoder,
                'image/webp' => new WebpEncoder($target === $mime ? $quality : self::WEBP_QUALITY, true),
                default => new JpegEncoder($quality, false, true),
            })->toString();
        } catch (Throwable $e) {
            report($e);

            return $shrink ? 'This image could not be shrunk.' : self::result($bytes, $mime, $width, $height, null);
        }

        if ($encoded === '') {
            return $shrink ? 'This image could not be shrunk.' : self::result($bytes, $mime, $width, $height, null);
        }

        $resized = $image->width() !== $width || $image->height() !== $height;

        if (! $resized && strlen($encoded) >= strlen($bytes)) {
            return self::result($bytes, $mime, $width, $height, null);
        }

        return self::result($encoded, $target, $image->width(), $image->height(), strlen($bytes));
    }

    public static function isWebp(?string $mediaPath): bool
    {
        return $mediaPath !== null && str_ends_with(strtolower($mediaPath), '.webp');
    }

    /**
     * @param  array{bytes: string, mime: string, ext: string, width: int, height: int, original_size: int|null, hash: string}  $file
     */
    public static function store(CustomEmoji $emoji, array $file, ?string $disk = null): bool
    {
        $disk = $disk ?? self::targetDisk();
        $path = 'emoji/'.$file['hash'].'.'.$file['ext'];

        try {
            $target = Storage::disk($disk);

            if (! $target->exists('public/'.$path) && ! $target->put('public/'.$path, $file['bytes'], 'public')) {
                return false;
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $oldDisk = $emoji->disk;
        $oldPath = $emoji->media_path;

        $emoji->forceFill([
            'disk' => $disk,
            'media_path' => $path,
            'hash' => $file['hash'],
            'size' => strlen($file['bytes']),
            'width' => $file['width'],
            'height' => $file['height'],
            'original_size' => $file['original_size'],
        ])->save();

        if ($oldPath && ($oldPath !== $path || self::diskName($oldDisk) !== $disk)) {
            self::deleteLater($oldDisk, $oldPath);
        }

        self::forget($emoji);

        return true;
    }

    public static function deleteLater(?string $disk, ?string $mediaPath): void
    {
        if (! $mediaPath) {
            return;
        }

        DeleteCustomEmojiFile::dispatch(self::diskName($disk), $mediaPath)
            ->delay(now()->addHours(self::GRACE_HOURS))
            ->onQueue('low');
    }

    public static function inUse(string $disk, string $mediaPath): bool
    {
        return CustomEmoji::query()
            ->where('media_path', $mediaPath)
            ->when(
                $disk === self::localDisk(),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('disk')->orWhere('disk', $disk)),
                fn ($q) => $q->where('disk', $disk)
            )
            ->exists();
    }

    public static function deleteIfUnused(string $disk, string $mediaPath): bool
    {
        if (self::inUse($disk, $mediaPath)) {
            return false;
        }

        try {
            return (bool) Storage::disk($disk)->delete('public/'.$mediaPath);
        } catch (Throwable) {
            return false;
        }
    }

    public static function forget(CustomEmoji ...$emoji): void
    {
        Cache::forget('pf:custom_emoji');

        foreach ($emoji as $item) {
            CustomEmoji::forget((string) $item->shortcode, $item->uri ? $item->domain : null);
        }
    }

    /**
     * @return array{bytes: string, mime: string, ext: string, width: int, height: int, original_size: int|null, hash: string}
     */
    protected static function result(string $bytes, string $mime, int $width, int $height, ?int $originalSize): array
    {
        return [
            'bytes' => $bytes,
            'mime' => $mime,
            'ext' => self::MIMES[$mime],
            'width' => $width,
            'height' => $height,
            'original_size' => $originalSize,
            'hash' => hash('sha256', $bytes),
        ];
    }

    protected static function flag(string $key): bool
    {
        $value = config_cache($key);

        if ($value === null || $value === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
