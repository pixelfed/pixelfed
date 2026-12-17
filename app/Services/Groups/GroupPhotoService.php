<?php

namespace App\Services\Groups;

use App\Models\GroupMedia;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Vips\Core as VipsCore;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ProfileInterface;
use Throwable;

class GroupPhotoService
{
    public const MAX_EDGE = 2048;

    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const CONVERTED = 'converted';

    public const SKIPPED = 'skipped';

    public const MISSING = 'missing';

    public const FAILED = 'failed';

    public static function eligible(GroupMedia $media): bool
    {
        $stored = $media->getAttributes();

        return empty($stored['skip_optimize'])
            && empty($stored['url'])
            && empty($stored['provider'])
            && str_starts_with((string) ($stored['media_path'] ?? ''), 'public/')
            && in_array($stored['mime'] ?? null, self::TYPES, true)
            && ! GroupGifService::isGifv($media)
            && ! self::converted($media);
    }

    public static function converted(GroupMedia $media): bool
    {
        return is_array($media->metadata) && is_array($media->metadata['webp'] ?? null);
    }

    public static function optimize(GroupMedia $media): bool
    {
        if (! self::eligible($media)) {
            return false;
        }

        $original = $media->media_path;
        $local = Storage::path($original);

        if (! is_file($local)) {
            return false;
        }

        $bytes = (string) file_get_contents($local);
        $photo = self::encode($bytes, $media);

        if ($photo === null) {
            return false;
        }

        $target = self::target($original);

        if (! Storage::put($target, $photo['bytes'], 'public')) {
            return false;
        }

        Storage::delete($original);
        self::record($media, $target, $photo, strlen($bytes));

        return true;
    }

    public static function convertStored(GroupMedia $media, bool $keepOriginal = false): string
    {
        if (! self::eligible($media)) {
            return self::SKIPPED;
        }

        $original = $media->media_path;
        $local = Storage::path($original);
        $cloud = $media->cdn_url ? self::cloud() : null;

        if ($media->cdn_url && $cloud === null) {
            return self::SKIPPED;
        }

        try {
            $bytes = match (true) {
                is_file($local) => file_get_contents($local),
                $cloud !== null && $cloud->exists($original) => $cloud->get($original),
                default => null,
            };
        } catch (Throwable $e) {
            Log::warning(sprintf('GroupPhotoService: could not read group media %s [%s]: %s', $media->id, $e::class, $e->getMessage()));

            return self::FAILED;
        }

        if (! is_string($bytes) || $bytes === '') {
            return self::MISSING;
        }

        $photo = self::encode($bytes, $media);

        if ($photo === null) {
            return self::FAILED;
        }

        $target = self::target($original);

        try {
            if ($cloud !== null) {
                if (! $cloud->put($target, $photo['bytes'], 'public')) {
                    return self::FAILED;
                }

                $media->cdn_url = $cloud->url($target);
            } elseif (! Storage::put($target, $photo['bytes'], 'public')) {
                return self::FAILED;
            }

            if (! $keepOriginal) {
                $cloud?->delete($original);

                if (is_file($local)) {
                    Storage::delete($original);
                }
            }
        } catch (Throwable $e) {
            Log::warning(sprintf('GroupPhotoService: could not store group media %s [%s]: %s', $media->id, $e::class, $e->getMessage()));

            return self::FAILED;
        }

        self::record($media, $target, $photo, strlen($bytes));
        self::forget($media);

        return self::CONVERTED;
    }

    public static function quality(): int
    {
        $quality = (int) config_cache('pixelfed.image_quality');

        return $quality >= 1 && $quality <= 100 ? min($quality, 99) : 80;
    }

    public static function animated(string $bytes): bool
    {
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return substr($bytes, 12, 4) === 'VP8X' && strlen($bytes) > 20 && (ord($bytes[20]) & 0x02) === 0x02;
        }

        if (str_starts_with($bytes, "\x89PNG")) {
            $control = strpos($bytes, 'acTL');
            $data = strpos($bytes, 'IDAT');

            return $control !== false && ($data === false || $control < $data);
        }

        return false;
    }

    protected static function encode(string $bytes, GroupMedia $media): ?array
    {
        if (self::animated($bytes)) {
            return null;
        }

        try {
            $image = ImageDriverManager::createImageManager()->decodeBinary($bytes);

            if ($image->isAnimated()) {
                return null;
            }

            $profile = self::profile($image);

            if ($image->width() > self::MAX_EDGE || $image->height() > self::MAX_EDGE) {
                $image->scaleDown(self::MAX_EDGE, self::MAX_EDGE);
            }

            $core = $image->core();

            if ($core instanceof VipsCore) {
                VipsCore::ensureInMemory($core);
            }

            self::attach($image, $profile);

            $encoded = $image->encode(new WebpEncoder(self::quality(), true))->toString();

            if ($encoded === '') {
                return null;
            }

            return [
                'bytes' => $encoded,
                'width' => $image->width(),
                'height' => $image->height(),
                'blurhash' => Blurhash::fromImage($image),
            ];
        } catch (Throwable $e) {
            Log::warning(sprintf('GroupPhotoService: could not convert group media %s to WebP [%s]: %s', $media->id, $e::class, $e->getMessage()));

            return null;
        }
    }

    protected static function profile(ImageInterface $image): ?ProfileInterface
    {
        try {
            return $image->profile();
        } catch (Throwable) {
            return null;
        }
    }

    protected static function attach(ImageInterface $image, ?ProfileInterface $profile): void
    {
        if ($profile === null) {
            return;
        }

        try {
            $image->setProfile($profile);
        } catch (Throwable) {
            return;
        }
    }

    protected static function target(string $original): string
    {
        return pathinfo($original, PATHINFO_DIRNAME).'/'.Str::random(40).'.webp';
    }

    protected static function record(GroupMedia $media, string $path, array $photo, int $originalSize): void
    {
        $metadata = is_array($media->metadata) ? $media->metadata : [];
        $metadata['webp'] = ['from' => $media->mime, 'size' => $originalSize];

        $media->media_path = $path;
        $media->mime = 'image/webp';
        $media->size = strlen($photo['bytes']);
        $media->width = $photo['width'];
        $media->height = $photo['height'];
        $media->blurhash = $photo['blurhash'] ?? $media->blurhash;
        $media->metadata = $metadata;
        $media->save();
    }

    protected static function forget(GroupMedia $media): void
    {
        if ($media->is_comment) {
            GroupMediaService::delComment((int) $media->status_id);

            return;
        }

        GroupMediaService::del($media->status_id);
        GroupApiService::forgetPost($media->group_id, $media->status_id);
    }

    protected static function cloud(): ?Filesystem
    {
        return (bool) config_cache('pixelfed.cloud_storage') ? Storage::disk(config('filesystems.cloud')) : null;
    }
}
