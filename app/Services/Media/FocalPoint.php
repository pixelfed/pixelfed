<?php

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Support\Arr;

final class FocalPoint
{
    public const string PATTERN = '/^\s*[-+]?\d*\.?\d+\s*,\s*[-+]?\d*\.?\d+\s*$/';

    /**
     * @var array<string, array<string, string>>
     */
    public const array NOTE_CONTEXT_TERMS = [
        'focalPoint' => [
            '@container' => '@list',
            '@id' => 'http://joinmastodon.org/ns#focalPoint',
        ],
    ];

    /**
     * @return array{0: float, 1: float}|null
     */
    public static function parse(mixed $value): ?array
    {
        if (is_string($value)) {
            if (strlen($value) > 64 || ! preg_match(self::PATTERN, $value)) {
                return null;
            }
            $value = explode(',', $value);
        }

        if (! is_array($value) || ! array_is_list($value) || count($value) !== 2) {
            return null;
        }

        [$x, $y] = $value;

        if (! is_numeric($x) || ! is_numeric($y)) {
            return null;
        }

        $x = (float) $x;
        $y = (float) $y;

        if (! is_finite($x) || ! is_finite($y)) {
            return null;
        }

        return [self::clamp($x), self::clamp($y)];
    }

    /**
     * @param  array{0: float, 1: float}|null  $point
     */
    public static function apply(Media $media, ?array $point): void
    {
        if ($point === null || ($point[0] === 0.0 && $point[1] === 0.0)) {
            $media->focus_x = null;
            $media->focus_y = null;

            return;
        }

        $media->focus_x = $point[0];
        $media->focus_y = $point[1];
    }

    /**
     * @param  array<string, mixed>  $attachment
     */
    public static function applyRemote(Media $media, array $attachment): void
    {
        self::apply($media, self::parse($attachment['focalPoint'] ?? null));
    }

    public static function isSet(Media $media): bool
    {
        return $media->focus_x !== null && $media->focus_y !== null;
    }

    /**
     * @return array{x: float, y: float}
     */
    public static function forApi(Media $media): array
    {
        return [
            'x' => self::isSet($media) ? (float) $media->focus_x : 0.0,
            'y' => self::isSet($media) ? (float) $media->focus_y : 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $media
     * @return array{0: float, 1: float}
     */
    public static function activityPub(array $media): array
    {
        return self::parse([Arr::get($media, 'meta.focus.x', 0), Arr::get($media, 'meta.focus.y', 0)]) ?? [0.0, 0.0];
    }

    /**
     * @param  array<string, mixed>  $media
     * @return array{x: float, y: float}|null
     */
    public static function fromPayload(array $media): ?array
    {
        [$x, $y] = self::activityPub($media);

        return $x === 0.0 && $y === 0.0 ? null : ['x' => $x, 'y' => $y];
    }

    private static function clamp(float $value): float
    {
        $value = round(max(-1.0, min(1.0, $value)), 2);

        return $value === 0.0 ? 0.0 : $value;
    }
}
