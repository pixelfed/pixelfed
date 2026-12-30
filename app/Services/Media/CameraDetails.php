<?php

namespace App\Services\Media;

use App\Models\Media;

final class CameraDetails
{
    public const string MODE_SHOWN = 'shown';

    public const string MODE_OPT_IN = 'optin';

    public const string MODE_OFF = 'off';

    public const array MODES = [self::MODE_SHOWN, self::MODE_OPT_IN, self::MODE_OFF];

    public const array FIELDS = [
        'camera',
        'lens',
        'focal_length',
        'focal_length_35mm',
        'aperture',
        'shutter',
        'iso',
        'exposure_bias',
        'flash',
        'taken_at',
        'software',
    ];

    public const int MAX_TEXT = 64;

    public const string SHUTTER_PATTERN = '/^(1\/[1-9]\d{0,5}|\d{1,4}(\.\d{1,2})?)$/';

    public const string TAKEN_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?([+-]\d{2}:\d{2})?$/';

    private const array BRANDS = [
        'FUJIFILM' => 'Fujifilm',
        'FUJI PHOTO FILM CO., LTD.' => 'Fujifilm',
        'NIKON' => 'Nikon',
        'NIKON CORPORATION' => 'Nikon',
        'CANON' => 'Canon',
        'SONY' => 'Sony',
        'OLYMPUS' => 'Olympus',
        'OLYMPUS IMAGING CORP.' => 'Olympus',
        'OLYMPUS CORPORATION' => 'Olympus',
        'OM DIGITAL SOLUTIONS' => 'OM System',
        'PANASONIC' => 'Panasonic',
        'RICOH' => 'Ricoh',
        'RICOH IMAGING COMPANY, LTD.' => 'Ricoh',
        'PENTAX' => 'Pentax',
        'PENTAX CORPORATION' => 'Pentax',
        'LEICA' => 'Leica',
        'LEICA CAMERA AG' => 'Leica',
        'APPLE' => 'Apple',
        'SAMSUNG' => 'Samsung',
        'GOOGLE' => 'Google',
        'HUAWEI' => 'Huawei',
        'XIAOMI' => 'Xiaomi',
        'HASSELBLAD' => 'Hasselblad',
        'SIGMA' => 'Sigma',
        'DJI' => 'DJI',
        'GOPRO' => 'GoPro',
        'ONEPLUS' => 'OnePlus',
        'MOTOROLA' => 'Motorola',
        'KODAK' => 'Kodak',
        'EASTMAN KODAK COMPANY' => 'Kodak',
        'KONICA MINOLTA' => 'Konica Minolta',
        'MINOLTA CO., LTD.' => 'Minolta',
        'PHASE ONE' => 'Phase One',
        'NOTHING' => 'Nothing',
    ];

    public static function mode(): string
    {
        $mode = (string) config_cache('media.camera_details');

        return in_array($mode, self::MODES, true) ? $mode : self::MODE_SHOWN;
    }

    public static function enabled(): bool
    {
        return self::mode() !== self::MODE_OFF;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fromFile(string $path): ?array
    {
        $exif = ExifReader::read($path);

        return $exif === null ? null : self::fromExif($exif);
    }

    public static function capture(Media $media, string $path): void
    {
        if (! self::enabled() || ! str_starts_with((string) $media->mime, 'image/')) {
            return;
        }

        $source = self::fromFile($path);

        if ($source !== null) {
            $media->metadata = self::withSource($media->metadata, $source);
        }
    }

    /**
     * @param  array<string, mixed>  $exif
     * @return array<string, mixed>|null
     */
    public static function fromExif(array $exif): ?array
    {
        $camera = self::cameraName(self::text($exif['Make'] ?? null), self::text($exif['Model'] ?? null));
        $lens = self::lens(self::text($exif['LensModel'] ?? $exif['UndefinedTag:0xA434'] ?? null));

        $aperture = self::number($exif['FNumber'] ?? null);
        if ($aperture === null && ($apex = self::number($exif['ApertureValue'] ?? null)) !== null && $apex >= 0 && $apex < 20) {
            $aperture = 2 ** ($apex / 2);
        }

        $exposure = self::number($exif['ExposureTime'] ?? null);
        if ($exposure === null && ($apex = self::number($exif['ShutterSpeedValue'] ?? null)) !== null && $apex > -10 && $apex < 20) {
            $exposure = 2 ** (-$apex);
        }

        $iso = $exif['ISOSpeedRatings'] ?? $exif['PhotographicSensitivity'] ?? null;
        $flash = $exif['Flash'] ?? null;

        $details = [
            'camera' => $camera,
            'lens' => $lens,
            'focal_length' => self::range(self::number($exif['FocalLength'] ?? null), 0.1, 5000, 1),
            'focal_length_35mm' => self::intRange($exif['FocalLengthIn35mmFilm'] ?? null, 1, 5000),
            'aperture' => self::range($aperture, 0.5, 128, 1),
            'shutter' => self::shutter($exposure),
            'iso' => self::intRange(is_array($iso) ? reset($iso) : $iso, 1, 10_000_000),
            'exposure_bias' => self::range(self::number($exif['ExposureBiasValue'] ?? null), -20, 20, 1),
            'flash' => is_numeric($flash) ? ((int) $flash & 1) === 1 : null,
            'taken_at' => self::takenAt(
                self::text($exif['DateTimeOriginal'] ?? null),
                self::text($exif['OffsetTimeOriginal'] ?? $exif['UndefinedTag:0x9011'] ?? null)
            ),
            'software' => self::software(self::text($exif['Software'] ?? null), $camera),
        ];

        return self::compact($details);
    }

    /**
     * @return array{source: array<string, mixed>|null, camera: array<string, mixed>|null, hidden: bool}
     */
    public static function read(mixed $metadata): array
    {
        $empty = ['source' => null, 'camera' => null, 'hidden' => false];
        $data = is_string($metadata) ? json_decode($metadata, true) : $metadata;

        if (! is_array($data)) {
            return $empty;
        }

        if (($data['v'] ?? null) === 2) {
            return [
                'source' => is_array($data['source'] ?? null) ? self::clean($data['source']) : null,
                'camera' => is_array($data['camera'] ?? null) ? self::clean($data['camera']) : null,
                'hidden' => (bool) ($data['hidden'] ?? false),
            ];
        }

        $legacy = self::fromExif(array_intersect_key($data, array_flip(['Make', 'Model', 'FNumber', 'ExposureTime', 'ISOSpeedRatings', 'ShutterSpeedValue'])));

        return ['source' => $legacy, 'camera' => $legacy, 'hidden' => false];
    }

    /**
     * @param  array{source: array<string, mixed>|null, camera: array<string, mixed>|null, hidden: bool}  $state
     */
    public static function encode(array $state): ?string
    {
        if ($state['source'] === null && $state['camera'] === null && ! $state['hidden']) {
            return null;
        }

        $json = json_encode([
            'v' => 2,
            'source' => $state['source'],
            'camera' => $state['camera'],
            'hidden' => $state['hidden'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json === false ? null : $json;
    }

    /**
     * @param  array<string, mixed>|null  $source
     */
    public static function withSource(mixed $metadata, ?array $source): ?string
    {
        $state = self::read($metadata);
        $edited = $state['camera'] !== null && $state['camera'] !== $state['source'];

        $state['source'] = $source;
        $state['camera'] = $edited ? $state['camera'] : $source;

        return self::encode($state);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $current
     * @return array<string, mixed>|null
     */
    public static function fromInput(array $input, ?array $current): ?array
    {
        $details = $current ?? [];

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $value = $input[$field];
            $details[$field] = match ($field) {
                'camera', 'lens', 'software' => self::text($value),
                'focal_length' => self::range(self::number($value), 0.1, 5000, 1),
                'focal_length_35mm' => self::intRange($value, 1, 5000),
                'aperture' => self::range(self::number($value), 0.5, 128, 1),
                'shutter' => self::shutterInput($value),
                'iso' => self::intRange($value, 1, 10_000_000),
                'exposure_bias' => self::range(self::number($value), -20, 20, 1),
                'flash' => $value === null ? null : (bool) $value,
                'taken_at' => self::takenAtInput($value),
            };
        }

        return self::compact($details);
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function clean(array $details): array
    {
        return array_merge(array_intersect_key(array_flip(self::FIELDS), $details), array_intersect_key($details, array_flip(self::FIELDS)));
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>|null
     */
    private static function compact(array $details): ?array
    {
        $details = array_filter(
            array_intersect_key($details, array_flip(self::FIELDS)),
            fn ($value) => $value !== null && $value !== ''
        );

        if ($details === [] || array_keys($details) === ['flash']) {
            return null;
        }

        return array_merge(array_intersect_key(array_flip(self::FIELDS), $details), $details);
    }

    public static function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        if (! is_scalar($value)) {
            return null;
        }

        $text = (string) $value;
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }

        $text = (string) preg_replace('/[\p{C}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : mb_substr($text, 0, self::MAX_TEXT);
    }

    public static function number(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^(-?\d+)\/(-?\d+)$/', $value, $m)) {
            return (int) $m[2] === 0 ? null : (int) $m[1] / (int) $m[2];
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private static function range(?float $value, float $min, float $max, int $precision): ?float
    {
        if ($value === null || $value < $min || $value > $max) {
            return null;
        }

        return round($value, $precision);
    }

    private static function intRange(mixed $value, int $min, int $max): ?int
    {
        $number = self::number($value);

        if ($number === null || $number < $min || $number > $max) {
            return null;
        }

        return (int) round($number);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function splitCamera(string $camera): array
    {
        $brands = array_unique(array_values(self::BRANDS));
        usort($brands, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($brands as $brand) {
            if (strcasecmp($camera, $brand) === 0) {
                return [$brand, null];
            }

            if (stripos($camera, $brand.' ') === 0) {
                $model = trim(substr($camera, strlen($brand)));

                return [$brand, $model === '' ? null : $model];
            }
        }

        return [null, $camera];
    }

    private static function cameraName(?string $make, ?string $model): ?string
    {
        $brand = $make === null ? null : self::brand($make);

        if ($model === null) {
            return $brand;
        }

        if ($brand === null) {
            return $model;
        }

        if (strcasecmp($model, $brand) === 0) {
            return $brand;
        }

        if (stripos($model, $brand.' ') === 0) {
            return $brand.substr($model, strlen($brand));
        }

        if (stripos($model, $make.' ') === 0) {
            return $brand.substr($model, strlen($make));
        }

        return mb_substr($brand.' '.$model, 0, self::MAX_TEXT);
    }

    private static function brand(string $make): string
    {
        $upper = strtoupper($make);

        if (isset(self::BRANDS[$upper])) {
            return self::BRANDS[$upper];
        }

        $first = strtoupper(strtok($make, ' ') ?: $make);
        if (isset(self::BRANDS[$first])) {
            return self::BRANDS[$first];
        }

        $name = trim((string) preg_replace('/[\s,]+(corporation|corp\.?|co\.?,? ?ltd\.?|inc\.?|ag|gmbh|imaging|company|ltd\.?)\b\.?/i', '', $make));

        return $name !== '' && $name === strtoupper($name) && strlen($name) > 3 ? ucwords(strtolower($name)) : ($name ?: $make);
    }

    private static function lens(?string $lens): ?string
    {
        if ($lens === null || preg_match('/^[\s\-]*$/', $lens) || preg_match('/^0(\.0)?\s*mm\s*f\/?\s*0(\.0)?$/i', $lens)) {
            return null;
        }

        return $lens;
    }

    private static function software(?string $software, ?string $camera): ?string
    {
        if ($software === null || ! preg_match('/\p{L}{3}/u', $software)) {
            return null;
        }

        if (preg_match('/\b(ver\.?|version|firmware)\s*\d|^v?\d|hdr\+/i', $software) || (! str_contains($software, ' ') && preg_match('/\d/', $software))) {
            return null;
        }

        if ($camera !== null) {
            $model = trim((string) strrchr(' '.$camera, ' '));
            if ($model !== '' && stripos($software, $model) !== false) {
                return null;
            }
        }

        return trim((string) preg_replace('/\s*\((macintosh|windows|win|mac|ios|android)\)\s*$/i', '', $software)) ?: null;
    }

    private static function shutter(?float $seconds): ?string
    {
        if ($seconds === null || $seconds <= 0 || $seconds > 3600) {
            return null;
        }

        if ($seconds >= 0.5) {
            $text = number_format($seconds, $seconds >= 10 ? 0 : 1, '.', '');

            return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
        }

        return '1/'.max(1, (int) round(1 / $seconds));
    }

    private static function shutterInput(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $text = trim((string) (is_scalar($value) ? $value : ''));

        if (! preg_match(self::SHUTTER_PATTERN, $text)) {
            return null;
        }

        return str_contains($text, '/') ? $text : self::shutter((float) $text);
    }

    private static function takenAt(?string $date, ?string $offset): ?string
    {
        if ($date === null || ! preg_match('/^(\d{4}):(\d{2}):(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/', $date, $m)) {
            return null;
        }

        [, $y, $mo, $d, $h, $mi, $s] = array_map('intval', $m);

        if ($y < 1900 || $y > 2100 || ! checkdate($mo, $d, $y) || $h > 23 || $mi > 59 || $s > 59) {
            return null;
        }

        $value = sprintf('%04d-%02d-%02dT%02d:%02d:%02d', $y, $mo, $d, $h, $mi, $s);

        return $offset !== null && preg_match('/^[+-]\d{2}:\d{2}$/', $offset) ? $value.$offset : $value;
    }

    private static function takenAtInput(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?([+-]\d{2}:\d{2})?$/', $value, $m)) {
            return null;
        }

        $seconds = ($m[6] ?? '') !== '' ? $m[6] : '00';
        $offset = ($m[7] ?? '') !== '' ? $m[7] : null;

        return self::takenAt("{$m[1]}:{$m[2]}:{$m[3]} {$m[4]}:{$m[5]}:{$seconds}", $offset);
    }
}
