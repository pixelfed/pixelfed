<?php

namespace App\Util\Media;

final class Palette
{
    public const int COLORS = 3;

    public const int LENGTH = self::COLORS * 6;

    private const int STEP = 2;

    private const int HUES = 18;

    private const float MIN_SHARE = 0.015;

    private const float MIN_CHROMA = 0.025;

    private const float MIN_HUE_GAP = 0.69;

    private const float STRONGEST = 0.4;

    private const float DARKEST = 0.15;

    private const float LIGHTEST = 0.97;

    private static array $linear = [];

    public static function fromPixels(array $rows): ?string
    {
        $pixels = self::toOklab($rows);

        if ($pixels === []) {
            return null;
        }

        $colors = self::pick($pixels) ?: [self::grey($pixels)];

        return implode('', array_map(self::toHex(...), $colors));
    }

    public static function split(?string $palette): array
    {
        return $palette ? str_split($palette, 6) : [];
    }

    public static function fromHex(string $hex): array
    {
        return self::toOklab([[array_map(hexdec(...), str_split($hex, 2))]])[0];
    }

    public static function chroma(string $hex): float
    {
        [, $a, $b] = self::fromHex($hex);

        return hypot($a, $b);
    }

    public static function blend(array $colors): string
    {
        return self::toHex(self::average(array_map(self::fromHex(...), array_values($colors))));
    }

    private static function pick(array $pixels): array
    {
        $groups = [];

        foreach ($pixels as [$lightness, $a, $b]) {
            $chroma = hypot($a, $b);

            if ($chroma < self::MIN_CHROMA || $lightness < self::DARKEST || $lightness > self::LIGHTEST) {
                continue;
            }

            $hue = (int) floor((atan2($b, $a) + M_PI) / (2 * M_PI) * self::HUES) % self::HUES;
            $groups[$hue][] = [$chroma, $lightness, $a, $b];
        }

        $candidates = [];

        foreach ($groups as $group) {
            $share = count($group) / count($pixels);

            if ($share < self::MIN_SHARE) {
                continue;
            }

            usort($group, fn (array $x, array $y) => $y[0] <=> $x[0]);
            $strongest = array_slice($group, 0, max(1, (int) (count($group) * self::STRONGEST)));
            [$chroma, $lightness, $a, $b] = self::average($strongest);

            $candidates[] = [
                'score' => sqrt($share) * min($chroma, 0.13) ** 1.1,
                'hue' => atan2($b, $a),
                'color' => [$lightness, $a, $b],
            ];
        }

        usort($candidates, fn (array $x, array $y) => $y['score'] <=> $x['score']);

        $picked = [];

        foreach ($candidates as $candidate) {
            foreach ($picked as $other) {
                if (cos($candidate['hue'] - $other['hue']) > cos(self::MIN_HUE_GAP)) {
                    continue 2;
                }
            }

            $picked[] = $candidate;

            if (count($picked) === self::COLORS) {
                break;
            }
        }

        return array_column($picked, 'color');
    }

    private static function grey(array $pixels): array
    {
        return [self::average($pixels)[0], 0.0, 0.0];
    }

    private static function average(array $values): array
    {
        $count = count($values);

        return array_map(
            fn (int $key) => array_sum(array_column($values, $key)) / $count,
            array_keys($values[0])
        );
    }

    private static function toOklab(array $rows): array
    {
        $linear = self::linear();
        $height = count($rows);
        $width = count($rows[0] ?? []);
        $pixels = [];

        for ($y = 0; $y < $height; $y += self::STEP) {
            for ($x = 0; $x < $width; $x += self::STEP) {
                [$red, $green, $blue] = $rows[$y][$x];
                $r = $linear[$red];
                $g = $linear[$green];
                $b = $linear[$blue];

                $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
                $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
                $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

                $pixels[] = [
                    0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
                    1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
                    0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
                ];
            }
        }

        return $pixels;
    }

    private static function toHex(array $color): string
    {
        [$lightness, $a, $b] = $color;

        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return sprintf(
            '%02x%02x%02x',
            self::toByte(4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s),
            self::toByte(-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s),
            self::toByte(-0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s),
        );
    }

    private static function toByte(float $value): int
    {
        $value = max(0.0, min(1.0, $value));
        $value = $value <= 0.0031308 ? 12.92 * $value : 1.055 * $value ** (1 / 2.4) - 0.055;

        return (int) round($value * 255);
    }

    private static function linear(): array
    {
        if (self::$linear === []) {
            for ($i = 0; $i < 256; $i++) {
                $value = $i / 255;
                self::$linear[$i] = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }
        }

        return self::$linear;
    }
}
