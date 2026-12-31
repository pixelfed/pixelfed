<?php

namespace App\Util;

class BrandPalette
{
    public const BLACK = '#111113';

    public const LEVELS = ['buttons', 'panels', 'full'];

    private const LIGHT = [
        'bg' => '#ffffff', 'surface' => '#ffffff', 'tile' => '#f5f5f7', 'screen' => '#e8e8ed', 'hover' => '#f0f0f2', 'hover-strong' => '#e2e2e7',
        'ink' => '#111113', 'ink-soft' => '#3a3a3c', 'mute' => '#6e6e73', 'line' => '#e5e5ea', 'edge' => '#d2d2d7',
        'accent' => '#0066cc', 'on-accent' => '#ffffff', 'primary' => '#111113', 'on-primary' => '#ffffff', 'primary-edge' => 'transparent', 'switch-on' => '#111113',
    ];

    private const DARK = [
        'bg' => '#0b0b0c', 'surface' => '#1c1c1e', 'tile' => '#161617', 'screen' => '#2c2c2e', 'hover' => '#2c2c2e', 'hover-strong' => '#3d3d40',
        'ink' => '#f5f5f7', 'ink-soft' => '#d2d2d7', 'mute' => '#a1a1a6', 'line' => '#2c2c2e', 'edge' => '#48484a',
        'accent' => '#4da3ff', 'on-accent' => '#0b0b0c', 'primary' => '#f5f5f7', 'on-primary' => '#0b0b0c', 'primary-edge' => 'transparent', 'switch-on' => '#4da3ff',
    ];

    private const TINTS = [
        'light' => ['bg' => 0.045, 'tile' => 0.13, 'screen' => 0.17, 'hover' => 0.13, 'hover-strong' => 0.17, 'line' => 0.2, 'edge' => 0.2],
        'dark' => ['bg' => 0.05, 'surface' => 0.09, 'tile' => 0.11, 'screen' => 0.13, 'hover' => 0.13, 'hover-strong' => 0.15, 'line' => 0.16, 'edge' => 0.16],
    ];

    public static function make(string $color, string $level): array
    {
        return [
            'light' => self::scheme($color, $level, false),
            'dark' => self::scheme($color, $level, true),
        ];
    }

    public static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    public static function textOn(string $color): string
    {
        foreach (['#ffffff', self::BLACK] as $text) {
            if (self::contrast($color, $text) >= 4.5) {
                return $text;
            }
        }

        return '#000000';
    }

    public static function isRed(string $color): bool
    {
        [$h, $s, $l] = self::hsl($color);

        return $s > 0.5 && $l > 0.3 && $l < 0.7 && ($h < 12 || $h > 345);
    }

    private static function scheme(string $color, string $level, bool $dark): array
    {
        $color = strtolower($color);
        $black = $color === self::BLACK;
        $page = $dark ? self::DARK : self::LIGHT;

        if (! $black) {
            $page['primary'] = $dark ? self::shift($color, 0.02, fn ($c) => self::contrast($c, self::DARK['bg']) >= 6) : $color;
            $page['on-primary'] = self::textOn($page['primary']);

            if (! $dark && self::contrast($color, $page['bg']) < 1.6) {
                $page['primary-edge'] = self::mix($color, '#000000', 0.35);
            }

            if ($level !== 'buttons') {
                [$h, $s] = self::hsl($color);
                $vivid = self::fromHsl($h, $s, 0.5);

                foreach (self::TINTS[$dark ? 'dark' : 'light'] as $token => $amount) {
                    $page[$token] = self::mix($page[$token], $vivid, $amount);
                }
            }

            $step = $dark ? 0.02 : -0.02;
            $behind = [$page['bg'], $page['tile'], $page['surface']];
            $reads = fn (string $c) => min(array_map(fn ($b) => self::contrast($c, $b), $behind)) >= 4.5;
            $page['mute'] = self::shift($page['mute'], $step, $reads);
            $page['accent'] = self::shift($color, $step, $reads);
            $page['on-accent'] = self::textOn($page['accent']);
            $page['switch-on'] = $page['primary'];
        }

        return ['page' => $page, 'bar' => $level === 'full' ? self::bar($color, $page, $dark, $black) : null];
    }

    private static function bar(string $color, array $page, bool $dark, bool $black): array
    {
        $bar = $black && $dark ? $page['surface'] : $color;
        $on = self::textOn($bar);
        $blend = function (float $amount) use ($bar, $on): string {
            for (; $amount > 0.02; $amount -= 0.02) {
                $mixed = self::mix($bar, $on, $amount);
                if (self::contrast($mixed, $on) >= 4.5) {
                    return $mixed;
                }
            }

            return $bar;
        };
        $mute = $on;

        for ($amount = 0.3; $amount > 0; $amount -= 0.05) {
            $mixed = self::mix($on, $bar, $amount);
            if (self::contrast($mixed, $bar) >= 4.5) {
                $mute = $mixed;
                break;
            }
        }

        return [
            'bg' => $bar, 'surface' => $blend(0.1), 'tile' => $blend(0.16), 'screen' => $blend(0.2), 'hover' => $blend(0.16), 'hover-strong' => $blend(0.22),
            'ink' => $on, 'ink-soft' => $on, 'mute' => $mute, 'line' => self::mix($bar, $on, 0.2), 'edge' => self::mix($bar, $on, 0.4),
            'accent' => $on, 'on-accent' => $bar, 'primary' => $on, 'on-primary' => $bar, 'primary-edge' => 'transparent', 'switch-on' => $on,
        ];
    }

    private static function shift(string $color, float $step, callable $done): string
    {
        [$h, $s, $l] = self::hsl($color);

        while (! $done($color) && $l > 0 && $l < 1) {
            $l = max(0, min(1, $l + $step));
            $color = self::fromHsl($h, $s, $l);
        }

        return $color;
    }

    private static function rgb(string $hex): array
    {
        return array_map(hexdec(...), str_split(substr($hex, 1), 2));
    }

    private static function mix(string $a, string $b, float $amount): string
    {
        return self::hex(array_map(fn ($x, $y) => $x + ($y - $x) * $amount, self::rgb($a), self::rgb($b)));
    }

    private static function hex(array $rgb): string
    {
        return '#'.implode('', array_map(fn ($v) => str_pad(dechex((int) round(max(0, min(255, $v)))), 2, '0', STR_PAD_LEFT), $rgb));
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, self::rgb($hex));
        $max = max($r, $g, $b);
        $delta = $max - min($r, $g, $b);
        $l = $max - $delta / 2;

        if ($delta == 0) {
            return [0.0, 0.0, $l];
        }

        $h = match (true) {
            $max == $r => fmod(($g - $b) / $delta + 6, 6),
            $max == $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        };

        return [$h * 60, $delta / (1 - abs(2 * $l - 1)), $l];
    }

    private static function fromHsl(float $h, float $s, float $l): string
    {
        $channel = function (int $n) use ($h, $s, $l) {
            $k = fmod($n + $h / 30, 12);

            return 255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1)));
        };

        return self::hex([$channel(0), $channel(8), $channel(4)]);
    }
}
