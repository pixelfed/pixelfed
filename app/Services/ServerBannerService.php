<?php

namespace App\Services;

use App\Models\ConfigCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ServerBannerService
{
    public const DEFAULT_PATH = 'public/headers/default.jpg';

    public const MAX_KB = 5000;

    public const MIN_WIDTH = 1500;

    public const MIN_HEIGHT = 500;

    private const KEEP = [
        'public/headers/.gitignore',
        'public/headers/default.jpg',
        'public/headers/missing.png',
    ];

    private const CACHES = [
        'api:v1:instance-data-response-v1',
        'api:v2:instance-data-response-v2',
        InstanceService::CACHE_KEY_BANNER_BLURHASH,
    ];

    public static function rules(): array
    {
        return [
            'required',
            'file',
            'mimes:jpg,jpeg,png',
            'max:'.self::MAX_KB,
            'dimensions:min_width='.self::MIN_WIDTH.',min_height='.self::MIN_HEIGHT,
        ];
    }

    public static function url(): ?string
    {
        $banner = config_cache('app.banner_image');

        if (! is_string($banner) || $banner === '' || str_ends_with($banner, 'headers/default.jpg')) {
            return null;
        }

        return $banner;
    }

    public static function store(UploadedFile $file): string
    {
        $path = $file->storePublicly('public/headers');

        abort_unless(is_string($path), 500, 'The banner could not be saved.');

        self::apply($path);

        return $path;
    }

    public static function put(string $jpeg): void
    {
        $path = 'public/headers/'.Str::random(40).'.jpg';

        abort_unless(Storage::put($path, $jpeg, 'public'), 500, 'The banner could not be saved.');

        self::apply($path);
    }

    public static function remove(): void
    {
        self::apply(self::DEFAULT_PATH);
    }

    private static function apply(string $path): void
    {
        BrandImageService::remove('banner');

        collect(Storage::files('public/headers'))
            ->reject(fn (string $name) => $name === $path || in_array($name, self::KEEP, true))
            ->each(fn (string $name) => Storage::delete($name));

        ConfigCacheService::put('app.banner_image', url(Storage::url($path)));
        ConfigCacheService::put('instance.banner.blurhash', '');

        $listing = self::listing();
        $listing['banner_image'] = $path;
        ConfigCacheService::put('pixelfed.directory', json_encode($listing, JSON_UNESCAPED_SLASHES));

        foreach (self::CACHES as $key) {
            Cache::forget($key);
        }
    }

    private static function listing(): array
    {
        $raw = ConfigCache::query()->where('k', 'pixelfed.directory')->value('v');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
