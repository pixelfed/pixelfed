<?php

namespace App\Services\Media;

use App\Models\Media;

final class ExifData
{
    public const int MAX_ITEMS = 64;

    public const int MAX_VALUE = 128;

    /**
     * @var array<string, string>
     */
    public const array NOTE_CONTEXT_TERMS = [
        'exifData' => 'http://schema.org/exifData',
        'PropertyValue' => 'http://schema.org/PropertyValue',
        'value' => 'http://schema.org/value',
    ];

    /**
     * @param  array<string, mixed>  $camera
     * @return list<array{'@type': string, name: string, value: string}>
     */
    public static function toActivityPub(array $camera, bool $date): array
    {
        $tags = [];
        $name = CameraDetails::text($camera['camera'] ?? null);

        if ($name !== null) {
            [$tags['Make'], $tags['Model']] = CameraDetails::splitCamera($name);
        }

        $aperture = self::decimal($camera['aperture'] ?? null);
        $bias = CameraDetails::number($camera['exposure_bias'] ?? null);
        $flash = $camera['flash'] ?? null;

        $tags['LensModel'] = CameraDetails::text($camera['lens'] ?? null);
        $tags['FocalLength'] = self::withUnit($camera['focal_length'] ?? null, ' mm');
        $tags['FocalLengthIn35mmFilm'] = self::withUnit($camera['focal_length_35mm'] ?? null, ' mm');
        $tags['FNumber'] = $aperture === null ? null : 'f/'.$aperture;
        $tags['ExposureTime'] = CameraDetails::text($camera['shutter'] ?? null);
        $tags['PhotographicSensitivity'] = self::decimal($camera['iso'] ?? null);
        $tags['ExposureBiasValue'] = $bias === null ? null : ($bias > 0 ? '+' : '').self::decimal($bias).' EV';
        $tags['Flash'] = is_bool($flash) ? ($flash ? 'Flash fired' : 'Flash did not fire') : null;

        if ($date && is_string($camera['taken_at'] ?? null) && preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2}:\d{2})([+-]\d{2}:\d{2})?$/', $camera['taken_at'], $m)) {
            $tags['DateTime'] = "{$m[1]}:{$m[2]}:{$m[3]} {$m[4]}";
            $tags['OffsetTime'] = ($m[5] ?? '') !== '' ? $m[5] : null;
        }

        $tags['Software'] = CameraDetails::text($camera['software'] ?? null);

        $out = [];

        foreach ($tags as $tag => $value) {
            if ($value !== null && $value !== '') {
                $out[] = ['@type' => 'PropertyValue', 'name' => $tag, 'value' => $value];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fromActivityPub(mixed $exifData): ?array
    {
        if (! is_array($exifData) || ! array_is_list($exifData)) {
            return null;
        }

        $tags = [];

        foreach (array_slice($exifData, 0, self::MAX_ITEMS) as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null)) {
                continue;
            }

            $value = $item['value'] ?? null;

            if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value !== '' && mb_strlen($value) <= self::MAX_VALUE) {
                $tags[$item['name']] ??= $value;
            }
        }

        [$taken, $offset] = self::takenAt($tags['DateTimeOriginal'] ?? $tags['DateTime'] ?? null);

        $exif = array_filter([
            'Make' => $tags['Make'] ?? null,
            'Model' => $tags['Model'] ?? null,
            'LensModel' => $tags['LensModel'] ?? null,
            'FocalLength' => self::leadingNumber($tags['FocalLength'] ?? null),
            'FocalLengthIn35mmFilm' => self::leadingNumber($tags['FocalLengthIn35mmFilm'] ?? null),
            'FNumber' => self::leadingNumber($tags['FNumber'] ?? null),
            'ExposureTime' => self::leadingNumber($tags['ExposureTime'] ?? null),
            'ISOSpeedRatings' => self::leadingNumber($tags['PhotographicSensitivity'] ?? $tags['ISOSpeedRatings'] ?? null),
            'ExposureBiasValue' => self::leadingNumber($tags['ExposureBiasValue'] ?? null),
            'Flash' => self::flash($tags['Flash'] ?? null),
            'DateTimeOriginal' => $taken,
            'OffsetTimeOriginal' => $offset ?? $tags['OffsetTimeOriginal'] ?? $tags['OffsetTime'] ?? null,
            'Software' => $tags['Software'] ?? null,
        ], fn ($value) => $value !== null);

        return $exif === [] ? null : CameraDetails::fromExif($exif);
    }

    /**
     * @param  array<string, mixed>  $attachment
     */
    public static function applyRemote(Media $media, array $attachment): void
    {
        if (! CameraDetails::enabled()) {
            return;
        }

        $camera = self::fromActivityPub($attachment['exifData'] ?? null);

        if ($camera !== null) {
            $media->metadata = CameraDetails::encode(['source' => $camera, 'camera' => $camera, 'hidden' => false]);
        }
    }

    private static function decimal(mixed $value): ?string
    {
        $number = CameraDetails::number($value);

        if ($number === null) {
            return null;
        }

        $text = number_format(abs($number) < 1e-9 ? 0 : $number, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    private static function withUnit(mixed $value, string $unit): ?string
    {
        $number = self::decimal($value);

        return $number === null ? null : $number.$unit;
    }

    private static function leadingNumber(?string $value): ?string
    {
        if ($value === null || ! preg_match('/[-+]?\d+(?:\.\d+)?(?:\/\d+)?/', $value, $m)) {
            return null;
        }

        return ltrim($m[0], '+');
    }

    private static function flash(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        $text = strtolower($value);

        if (preg_match('/did not fire|not fired|no flash|^(off|false|no)$/', $text)) {
            return 0;
        }

        return preg_match('/\bfired\b|^(on|true|yes)$/', $text) ? 1 : null;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function takenAt(?string $value): array
    {
        if ($value === null) {
            return [null, null];
        }

        if (preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return [$value, null];
        }

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?(Z|[+-]\d{2}:\d{2})?$/', $value, $m)) {
            return [null, null];
        }

        $seconds = ($m[6] ?? '') !== '' ? $m[6] : '00';
        $zone = $m[7] ?? '';

        return ["{$m[1]}:{$m[2]}:{$m[3]} {$m[4]}:{$m[5]}:{$seconds}", $zone === '' ? null : ($zone === 'Z' ? '+00:00' : $zone)];
    }
}
