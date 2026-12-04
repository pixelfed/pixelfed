<?php

namespace App\Services;

use App\Models\UserSetting;
use Illuminate\Support\Facades\Cache;

class ProfileDisplayService
{
    public const string CACHE_KEY = 'pf:services:profile-display:v1:';

    public const string SETTING = 'profile_display';

    public const array POSTS = ['grid', 'portrait', 'masonry', 'rows'];

    public const array COLUMNS = [2, 3, 4];

    public const array SPACING = ['none', 'small', 'large'];

    public const array CORNERS = ['none', 'light', 'rounded'];

    public const array START = ['posts', 'collections'];

    /**
     * @var array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool}
     */
    public const array DEFAULTS = [
        'posts' => 'grid',
        'columns' => 3,
        'spacing' => 'small',
        'corners' => 'light',
        'start' => 'posts',
        'shares' => true,
        'switch' => true,
    ];

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool}
     */
    public static function get(int|string $profileId, int|string|null $userId): array
    {
        if (! $userId) {
            return self::DEFAULTS;
        }

        $value = Cache::remember(self::CACHE_KEY.$profileId, 604800, function () use ($userId) {
            $other = UserSetting::query()->where('user_id', $userId)->value('other');

            return self::fromOther(is_string($other) ? json_decode($other, true) : $other);
        });

        return is_array($value) ? self::normalize($value) : self::DEFAULTS;
    }

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool}
     */
    public static function fromOther(mixed $other): array
    {
        return self::normalize(is_array($other) ? ($other[self::SETTING] ?? []) : []);
    }

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool}
     */
    public static function normalize(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $pick = fn (string $key, array $allowed) => in_array($value[$key] ?? null, $allowed, true) ? $value[$key] : self::DEFAULTS[$key];
        $columns = is_numeric($value['columns'] ?? null) ? (int) $value['columns'] : self::DEFAULTS['columns'];

        return [
            'posts' => $pick('posts', self::POSTS),
            'columns' => in_array($columns, self::COLUMNS, true) ? $columns : self::DEFAULTS['columns'],
            'spacing' => $pick('spacing', self::SPACING),
            'corners' => $pick('corners', self::CORNERS),
            'start' => $pick('start', self::START),
            'shares' => is_bool($value['shares'] ?? null) ? $value['shares'] : self::DEFAULTS['shares'],
            'switch' => is_bool($value['switch'] ?? null) ? $value['switch'] : self::DEFAULTS['switch'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool}
     */
    public static function save(UserSetting $settings, int|string $profileId, array $changes): array
    {
        $other = is_array($settings->other) ? $settings->other : [];
        $display = self::normalize(array_merge(self::fromOther($other), $changes));

        $other[self::SETTING] = $display;
        $settings->other = $other;
        $settings->save();

        self::forget($profileId);

        return $display;
    }

    public static function forget(int|string|null $profileId): void
    {
        if ($profileId) {
            Cache::forget(self::CACHE_KEY.$profileId);
        }
    }
}
