<?php

namespace App\Services;

use App\Models\Profile;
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

    public const array COLLECTION_STYLES = ['square', 'portrait', 'circle', 'mosaic', 'stack', 'overlay'];

    public const array KIT_STYLES = ['faces', 'covers', 'rows'];

    public const int MAX_PINNED_COLLECTIONS = 6;

    /**
     * @var array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
     */
    public const array DEFAULTS = [
        'posts' => 'grid',
        'columns' => 3,
        'spacing' => 'small',
        'corners' => 'light',
        'start' => 'posts',
        'shares' => true,
        'switch' => true,
        'large_pin' => false,
        'collection_style' => 'square',
        'kit_style' => 'covers',
        'pinned_collections' => [],
    ];

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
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
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
     */
    public static function fromOther(mixed $other): array
    {
        return self::normalize(is_array($other) ? ($other[self::SETTING] ?? []) : []);
    }

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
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
            'large_pin' => is_bool($value['large_pin'] ?? null) ? $value['large_pin'] : self::DEFAULTS['large_pin'],
            'collection_style' => $pick('collection_style', self::COLLECTION_STYLES),
            'kit_style' => $pick('kit_style', self::KIT_STYLES),
            'pinned_collections' => self::collectionIds($value['pinned_collections'] ?? []),
        ];
    }

    /**
     * @return list<string>
     */
    public static function collectionIds(mixed $value): array
    {
        $ids = array_map(fn ($id) => (string) $id, array_filter(is_array($value) ? $value : [], fn ($id) => is_numeric($id) && (int) $id > 0));

        return array_slice(array_values(array_unique($ids)), 0, self::MAX_PINNED_COLLECTIONS);
    }

    /**
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
     */
    public static function forProfile(int|string $profileId): array
    {
        $userId = Cache::remember(self::CACHE_KEY.'user:'.$profileId, 604800, fn () => Profile::query()->whereKey($profileId)->value('user_id'));

        return self::get($profileId, $userId ? (int) $userId : null);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array{posts: string, columns: int, spacing: string, corners: string, start: string, shares: bool, switch: bool, large_pin: bool, collection_style: string, kit_style: string, pinned_collections: list<string>}
     */
    public static function save(UserSetting $settings, int|string $profileId, array $changes): array
    {
        $other = is_array($settings->other) ? $settings->other : [];
        $before = self::fromOther($other)['pinned_collections'];
        $display = self::normalize(array_merge(self::fromOther($other), $changes));

        $other[self::SETTING] = $display;
        $settings->other = $other;
        $settings->save();

        self::forget($profileId);
        CollectionFederationService::pinsChanged((int) $profileId, $before, $display['pinned_collections']);

        return $display;
    }

    public static function forget(int|string|null $profileId): void
    {
        if ($profileId) {
            Cache::forget(self::CACHE_KEY.$profileId);
        }
    }
}
