<?php

namespace App\Services;

use App\Models\UIKit;
use App\Util\Media\ImageDriverManager;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Alignment;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

class BrandImageService
{
    public const MAX_KB = 10240;

    public const MAX_EDGE = 8000;

    public const DIRECTORY = 'public/branding';

    private const KEEP = ['mail', 'share', 'avatar'];

    public const SLOTS = [
        'logo' => ['min' => [128, 128], 'square' => true, 'files' => ['small', 'large', 'tab', 'touch', 'app192', 'app512', 'mask192', 'mask512', 'mail']],
        'logo_dark' => ['min' => [128, 128], 'square' => true, 'files' => ['small', 'large', 'mail']],
        'icon' => ['min' => [512, 512], 'square' => true, 'files' => ['tab', 'touch', 'app192', 'app512', 'mask192', 'mask512', 'mail']],
        'icon_dark' => ['min' => [128, 128], 'square' => true, 'files' => ['mail']],
        'favicon' => ['min' => [32, 32], 'square' => true, 'files' => ['tab']],
        'app' => ['min' => [192, 192], 'square' => true, 'files' => ['touch', 'app192', 'app512', 'mask192', 'mask512']],
        'link' => ['min' => [600, 315], 'square' => false, 'files' => ['share']],
        'email' => ['min' => [40, 26], 'square' => false, 'files' => ['mail']],
        'wide' => ['min' => [80, 30], 'square' => false, 'files' => ['wide']],
        'banner' => ['min' => [1500, 500], 'square' => false, 'files' => ['cover', 'cover_small']],
        'login' => ['min' => [600, 400], 'square' => false, 'files' => ['cover', 'cover_small']],
        'avatar' => ['min' => [200, 200], 'square' => true, 'files' => ['avatar']],
    ];

    public static function rules(string $slot): array
    {
        [$width, $height] = self::SLOTS[$slot]['min'];

        return ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB, "dimensions:min_width={$width},min_height={$height},max_width=".self::MAX_EDGE.',max_height='.self::MAX_EDGE];
    }

    public static function store(string $slot, UploadedFile $file, array $extra = []): bool
    {
        $bytes = (string) $file->get();
        $name = $slot.'-'.strtolower(Str::random(12));
        $files = [];

        foreach (self::SLOTS[$slot]['files'] as $variant) {
            $image = self::read($bytes);

            if (self::SLOTS[$slot]['square'] && $image->width() !== $image->height()) {
                $edge = min($image->width(), $image->height());
                $image->cover($edge, $edge);
            }

            [$image, $extension] = self::variant($variant, $image);
            [$contents, $extension] = self::encode($image, $extension, str_starts_with($variant, 'cover'));
            $path = self::DIRECTORY."/{$name}-{$variant}.{$extension}";

            abort_unless(Storage::put($path, $contents, ['visibility' => 'public', 'directory_visibility' => 'public']), 500, 'The image could not be saved.');

            $files[$variant] = ['path' => $path, 'width' => $image->width(), 'height' => $image->height()];
        }

        if (in_array($slot, ['logo', 'logo_dark'], true)) {
            $extra['round'] = self::filled(self::read($bytes));
        } elseif ($slot === 'wide') {
            $extra['tones'] = self::tones(self::read($bytes)->scaleDown(48, 48));
        }

        $old = UIKit::where('k', "brand.image.{$slot}")->first()?->meta;
        UIKit::put("brand.image.{$slot}", $name, ['files' => $files, 'cdn' => false, ...$extra]);
        BrandingService::forget();
        self::delete($old);

        return ! BrandingService::cloudOn() || self::copyToCloud($slot);
    }

    public static function jpeg(UploadedFile $file): string
    {
        return self::read((string) $file->get())->scaleDown(1920, 1920)->encode(new JpegEncoder(85, false, true))->toString();
    }

    public static function remove(string $slot): void
    {
        $row = UIKit::where('k', "brand.image.{$slot}")->first();

        if (! $row) {
            return;
        }

        $meta = $row->meta;
        $row->delete();
        BrandingService::forget();
        self::delete($meta);
    }

    public static function copyToCloud(string $slot): bool
    {
        $row = UIKit::where('k', "brand.image.{$slot}")->first();

        if (! $row || empty($row->meta['files'])) {
            return true;
        }

        try {
            foreach ($row->meta['files'] as $file) {
                if (! self::cloud()->put($file['path'], (string) Storage::get($file['path']), ['visibility' => 'public', 'CacheControl' => 'public, max-age=31536000, immutable'])) {
                    return false;
                }
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $row->update(['meta' => [...$row->meta, 'cdn' => true]]);
        BrandingService::forget();

        return true;
    }

    public static function checkCloud(): ?string
    {
        $path = self::DIRECTORY.'/check-'.strtolower(Str::random(12)).'.txt';

        try {
            if (! self::cloud()->put($path, 'pixelfed', 'public')) {
                return 'The test file could not be saved to your bucket.';
            }
        } catch (Throwable) {
            return 'The test file could not be saved to your bucket.';
        }

        try {
            $opened = Http::timeout(10)->connectTimeout(5)->get(self::cloud()->url($path))->body() === 'pixelfed';
        } catch (Throwable) {
            $opened = false;
        }

        rescue(fn () => self::cloud()->delete($path), report: false);

        return $opened ? null : 'The test file did not open from your bucket. Make its files public, then try again.';
    }

    public static function cloudReady(): bool
    {
        return CloudDiskService::ready() && filled(CloudDiskService::config()['bucket'] ?? null);
    }

    public static function cloudHost(): ?string
    {
        return self::cloudReady() ? parse_url(self::cloudUrl('x'), PHP_URL_HOST) ?: null : null;
    }

    public static function cloudUrl(string $path): string
    {
        return self::cloud()->url($path);
    }

    private static function read(string $bytes): ImageInterface
    {
        return ImageDriverManager::createImageManager(['decodeAnimation' => false, 'autoOrientation' => true, 'strip' => true])->decodeBinary($bytes);
    }

    private static function encode(ImageInterface $image, string $extension, bool $photo): array
    {
        if ($extension === 'webp') {
            try {
                return [$image->encode(new WebpEncoder($photo ? 82 : 92, true))->toString(), 'webp'];
            } catch (Throwable) {
                $extension = $photo ? 'jpg' : 'png';
            }
        }

        return [$image->encode($extension === 'jpg' ? new JpegEncoder(85, false, true) : new PngEncoder)->toString(), $extension];
    }

    private static function cloud(): Cloud
    {
        return Storage::disk(CloudDiskService::name());
    }

    private static function delete(?array $meta): void
    {
        $paths = array_column(array_diff_key($meta['files'] ?? [], array_flip(self::KEEP)), 'path');

        if ($paths === []) {
            return;
        }

        Storage::delete($paths);

        if (! empty($meta['cdn'])) {
            rescue(fn () => self::cloud()->delete($paths), report: false);
        }
    }

    private static function variant(string $variant, ImageInterface $image): array
    {
        return match ($variant) {
            'small' => [$image->scaleDown(128, 128), 'webp'],
            'large' => [$image->scaleDown(256, 256), 'webp'],
            'tab' => [$image->scale(48, 48), 'png'],
            'touch' => [self::tile($image, 180), 'png'],
            'app192' => [$image->scale(192, 192), 'png'],
            'app512' => [$image->scale(512, 512), 'png'],
            'mask192' => [self::tile($image, 192), 'png'],
            'mask512' => [self::tile($image, 512), 'png'],
            'mail' => [$image->scaleDown(600, 78), 'png'],
            'share' => [$image->cover(1200, 630), 'jpg'],
            'wide' => [$image->scaleDown(720, 120), 'webp'],
            'cover' => [$image->scaleDown(1920, 1920), 'webp'],
            'cover_small' => [$image->scaleDown(960, 960), 'webp'],
            default => [$image->cover(400, 400), 'jpg'],
        };
    }

    private static function filled(ImageInterface $image): bool
    {
        $right = $image->width() - 1;
        $bottom = $image->height() - 1;

        return collect([[0, 0], [$right, 0], [0, $bottom], [$right, $bottom]])->every(fn (array $at) => ! $image->colorAt(...$at)->isTransparent());
    }

    private static function tones(ImageInterface $image): array
    {
        $tones = [];

        for ($y = 0; $y < $image->height(); $y++) {
            for ($x = 0; $x < $image->width(); $x++) {
                $color = $image->colorAt($x, $y);

                if (! $color->isTransparent()) {
                    $tone = '#'.substr(ltrim($color->toHex(), '#'), 0, 6);
                    $tones[$tone] = ($tones[$tone] ?? 0) + 1;
                }
            }
        }

        arsort($tones);

        return array_slice($tones, 0, 24, true);
    }

    private static function tile(ImageInterface $image, int $size): ImageInterface
    {
        if (self::filled($image)) {
            return $image->scale($size, $size);
        }

        $inner = (int) round($size * 0.72);

        return ImageDriverManager::createImageManager()->createImage($size, $size)->fill('#ffffff')->insert($image->scale($inner, $inner), alignment: Alignment::CENTER);
    }
}
