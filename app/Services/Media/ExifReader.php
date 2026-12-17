<?php

namespace App\Services\Media;

use RuntimeException;
use Throwable;

class ExifReader
{
    public const int MAX_BLOCK = 1048576;

    public const int MAX_META = 4194304;

    public const int MAX_BOXES = 4096;

    /**
     * @return array<string, mixed>|null
     */
    public static function read(string $path): ?array
    {
        if (! function_exists('exif_read_data') || ! is_file($path)) {
            return null;
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            $head = (string) fread($handle, 16);

            if (str_starts_with($head, "\xFF\xD8\xFF") || self::isTiff($head)) {
                return self::parse($path);
            }

            $block = match (true) {
                str_starts_with($head, "\x89PNG\r\n\x1A\n") => self::fromPng($handle),
                str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => self::fromWebp($handle),
                substr($head, 4, 4) === 'ftyp' => self::fromHeif($handle),
                default => null,
            };
        } catch (Throwable) {
            $block = null;
        } finally {
            fclose($handle);
        }

        return $block === null ? null : self::parseBlock($block);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function parseBlock(string $block): ?array
    {
        if (str_starts_with($block, "Exif\0\0")) {
            $block = substr($block, 6);
        }

        if (! self::isTiff($block)) {
            return null;
        }

        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            return null;
        }

        try {
            fwrite($stream, $block);
            rewind($stream);

            return self::parse($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  string|resource  $source
     * @return array<string, mixed>|null
     */
    protected static function parse($source): ?array
    {
        try {
            $exif = @exif_read_data($source);
        } catch (Throwable) {
            return null;
        }

        return is_array($exif) ? $exif : null;
    }

    protected static function isTiff(string $bytes): bool
    {
        return str_starts_with($bytes, "II*\0") || str_starts_with($bytes, "MM\0*");
    }

    /**
     * @param  resource  $handle
     */
    protected static function fromPng($handle): ?string
    {
        fseek($handle, 8);

        for ($i = 0; $i < self::MAX_BOXES; $i++) {
            $header = fread($handle, 8);

            if ($header === false || strlen($header) < 8) {
                return null;
            }

            $length = self::uint($header, 0, 4);
            $type = substr($header, 4, 4);

            if ($type === 'eXIf') {
                return $length > 0 && $length <= self::MAX_BLOCK ? self::take($handle, $length) : null;
            }

            if ($type === 'IEND' || fseek($handle, $length + 4, SEEK_CUR) !== 0) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  resource  $handle
     */
    protected static function fromWebp($handle): ?string
    {
        fseek($handle, 12);

        for ($i = 0; $i < self::MAX_BOXES; $i++) {
            $header = fread($handle, 8);

            if ($header === false || strlen($header) < 8) {
                return null;
            }

            $type = substr($header, 0, 4);
            $unpacked = unpack('V', $header, 4);

            if ($unpacked === false) {
                return null;
            }

            $size = $unpacked[1];

            if ($type === 'EXIF') {
                return $size > 0 && $size <= self::MAX_BLOCK ? self::take($handle, $size) : null;
            }

            if (fseek($handle, $size + ($size & 1), SEEK_CUR) !== 0) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  resource  $handle
     */
    protected static function fromHeif($handle): ?string
    {
        $meta = self::topLevelBox($handle, 'meta');

        if ($meta === null || strlen($meta) < 4) {
            return null;
        }

        $children = self::boxes($meta, 4);
        $id = isset($children['iinf']) ? self::exifItem($children['iinf']) : null;
        $location = $id !== null && isset($children['iloc']) ? self::itemLocation($children['iloc'], $id) : null;

        if ($location === null) {
            return null;
        }

        [$method, $extents] = $location;
        $data = '';

        foreach ($extents as [$offset, $length]) {
            if ($method === 1) {
                $idat = $children['idat'] ?? '';
                $data .= substr($idat, $offset, $length > 0 ? $length : null);
            } elseif ($method === 0 && $length > 0 && strlen($data) + $length <= self::MAX_BLOCK) {
                if (fseek($handle, $offset) !== 0) {
                    return null;
                }
                $data .= self::take($handle, $length) ?? '';
            } else {
                return null;
            }

            if (strlen($data) > self::MAX_BLOCK) {
                return null;
            }
        }

        if (strlen($data) < 8) {
            return null;
        }

        $tiff = substr($data, 4 + self::uint($data, 0, 4));

        if (self::isTiff($tiff)) {
            return $tiff;
        }

        $marker = strpos($data, "Exif\0\0");

        return $marker === false ? null : substr($data, $marker + 6);
    }

    /**
     * @param  resource  $handle
     */
    protected static function topLevelBox($handle, string $wanted): ?string
    {
        fseek($handle, 0);

        for ($i = 0; $i < self::MAX_BOXES; $i++) {
            $start = ftell($handle);
            $header = fread($handle, 8);

            if ($start === false || $header === false || strlen($header) < 8) {
                return null;
            }

            $size = self::uint($header, 0, 4);
            $type = substr($header, 4, 4);
            $headerLength = 8;

            if ($size === 1) {
                $large = fread($handle, 8);

                if ($large === false || strlen($large) < 8) {
                    return null;
                }

                $size = self::uint($large, 0, 8);
                $headerLength = 16;
            }

            if ($type === $wanted) {
                $length = $size === 0 ? (int) (fstat($handle)['size'] ?? 0) - $start - $headerLength : $size - $headerLength;

                return $length >= 0 && $length <= self::MAX_META ? self::take($handle, $length) : null;
            }

            if ($size < $headerLength || fseek($handle, $start + $size) !== 0) {
                return null;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected static function boxes(string $data, int $offset): array
    {
        $found = [];
        $end = strlen($data);

        for ($i = 0; $i < self::MAX_BOXES && $offset + 8 <= $end; $i++) {
            $size = self::uint($data, $offset, 4);
            $type = substr($data, $offset + 4, 4);
            $headerLength = 8;

            if ($size === 1) {
                $size = self::uint($data, $offset + 8, 8);
                $headerLength = 16;
            } elseif ($size === 0) {
                $size = $end - $offset;
            }

            if ($size < $headerLength || $offset + $size > $end) {
                break;
            }

            $found[$type] ??= substr($data, $offset + $headerLength, $size - $headerLength);
            $offset += $size;
        }

        return $found;
    }

    protected static function exifItem(string $iinf): ?int
    {
        $version = ord($iinf[0] ?? "\0");
        $offset = 4 + ($version === 0 ? 2 : 4);
        $end = strlen($iinf);

        for ($i = 0; $i < self::MAX_BOXES && $offset + 8 <= $end; $i++) {
            $size = self::uint($iinf, $offset, 4);

            if ($size < 8 || $offset + $size > $end) {
                return null;
            }

            if (substr($iinf, $offset + 4, 4) === 'infe') {
                $entry = substr($iinf, $offset + 8, $size - 8);
                $entryVersion = ord($entry[0] ?? "\0");

                if ($entryVersion >= 2) {
                    $idSize = $entryVersion === 2 ? 2 : 4;

                    if (substr($entry, 4 + $idSize + 2, 4) === 'Exif') {
                        return self::uint($entry, 4, $idSize);
                    }
                }
            }

            $offset += $size;
        }

        return null;
    }

    /**
     * @return array{0: int, 1: list<array{0: int, 1: int}>}|null
     */
    protected static function itemLocation(string $iloc, int $wanted): ?array
    {
        $version = ord($iloc[0] ?? "\0");
        $sizes = self::uint($iloc, 4, 1);
        $offsetSize = $sizes >> 4;
        $lengthSize = $sizes & 15;
        $more = self::uint($iloc, 5, 1);
        $baseSize = $more >> 4;
        $indexSize = $version === 1 || $version === 2 ? $more & 15 : 0;
        $idSize = $version < 2 ? 2 : 4;
        $count = self::uint($iloc, 6, $idSize);
        $offset = 6 + $idSize;

        for ($i = 0; $i < min($count, self::MAX_BOXES); $i++) {
            $id = self::uint($iloc, $offset, $idSize);
            $offset += $idSize;
            $method = 0;

            if ($version === 1 || $version === 2) {
                $method = self::uint($iloc, $offset, 2) & 15;
                $offset += 2;
            }

            $offset += 2;
            $base = self::uint($iloc, $offset, $baseSize);
            $offset += $baseSize;
            $extentCount = self::uint($iloc, $offset, 2);
            $offset += 2;
            $extents = [];

            for ($e = 0; $e < min($extentCount, self::MAX_BOXES); $e++) {
                $offset += $indexSize;
                $extentOffset = self::uint($iloc, $offset, $offsetSize);
                $offset += $offsetSize;
                $extentLength = self::uint($iloc, $offset, $lengthSize);
                $offset += $lengthSize;
                $extents[] = [$base + $extentOffset, $extentLength];
            }

            if ($id === $wanted) {
                return [$method, $extents];
            }
        }

        return null;
    }

    protected static function uint(string $data, int $offset, int $size): int
    {
        if ($size === 0) {
            return 0;
        }

        if ($size > 8 || $offset < 0 || $offset + $size > strlen($data)) {
            throw new RuntimeException('ExifReader: read past the end of a box');
        }

        $value = 0;

        for ($i = 0; $i < $size; $i++) {
            $value = ($value << 8) | ord($data[$offset + $i]);
        }

        if ($value < 0) {
            throw new RuntimeException('ExifReader: size out of range');
        }

        return $value;
    }

    /**
     * @param  resource  $handle
     */
    protected static function take($handle, int $length): ?string
    {
        if ($length < 1) {
            return $length === 0 ? '' : null;
        }

        $bytes = fread($handle, $length);

        return $bytes !== false && strlen($bytes) === $length ? $bytes : null;
    }
}
