<?php

namespace App\Services;

use App\Models\AdminShadowFilter;
use App\Models\Profile;
use Illuminate\Support\Facades\Cache;

class AdminShadowFilterService
{
    const CACHE_KEY = 'pf:services:asfs:';

    public static function queryFilter($name = 'hide_from_public_feeds')
    {
        return AdminShadowFilter::whereItemType(Profile::class)
            ->whereActive(1)
            ->where('hide_from_public_feeds', true)
            ->pluck('item_id')
            ->toArray();
    }

    public static function getHideFromPublicFeedsList($refresh = false)
    {
        $key = self::CACHE_KEY.'list:hide_from_public_feeds';
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 86400, function () {
            return AdminShadowFilter::whereItemType(Profile::class)
                ->whereActive(1)
                ->where('hide_from_public_feeds', true)
                ->pluck('item_id')
                ->toArray();
        });
    }

    public static function getHideEmbedsList(): array
    {
        return Cache::remember(self::CACHE_KEY.'list:hide_embeds', 86400, fn () => AdminShadowFilter::query()
            ->whereIn('item_type', [Profile::class, 'App\\Profile'])
            ->where('active', true)
            ->where('hide_embeds', true)
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    public static function canAddToPublicFeedByProfileId($profileId): bool
    {
        return ! in_array($profileId, self::getHideFromPublicFeedsList());
    }

    public static function refresh()
    {
        $keys = [
            self::CACHE_KEY.'list:hide_from_public_feeds',
            self::CACHE_KEY.'list:hide_embeds',
        ];

        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }
}
