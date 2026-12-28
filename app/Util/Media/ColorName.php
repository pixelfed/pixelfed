<?php

namespace App\Util\Media;

final class ColorName
{
    public const string GREY = 'grey';

    public const array NAMES = [
        'red', 'orange', 'yellow', 'lime', 'green', 'teal', 'aqua', 'blue', 'purple', 'pink', self::GREY,
    ];

    private const float MIN_CHROMA = 0.02;

    private const array HUES = [
        'pink' => 15,
        'red' => 37,
        'orange' => 78,
        'yellow' => 112,
        'lime' => 134,
        'green' => 168,
        'teal' => 205,
        'aqua' => 240,
        'blue' => 285,
        'purple' => 325,
    ];

    public static function of(string $hex): string
    {
        if (self::isGrey($hex)) {
            return self::GREY;
        }

        $hue = self::hue($hex);

        foreach (self::HUES as $name => $until) {
            if ($hue < $until) {
                return $name;
            }
        }

        return 'pink';
    }

    public static function sort(array $colors): array
    {
        $keys = [];

        foreach ($colors as $hex) {
            $keys[$hex] = self::isGrey($hex) ? 360.0 : self::hue($hex);
        }

        asort($keys);

        return array_map(strval(...), array_keys($keys));
    }

    private static function isGrey(string $hex): bool
    {
        return Palette::chroma($hex) < self::MIN_CHROMA;
    }

    private static function hue(string $hex): float
    {
        [, $a, $b] = Palette::fromHex($hex);

        return fmod(rad2deg(atan2($b, $a)) + 360, 360);
    }
}
