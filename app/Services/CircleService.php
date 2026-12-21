<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\CircleProfile;
use Illuminate\Support\Facades\Cache;

class CircleService
{
    public const MEMBERS_KEY = 'pf:circles:members:v1:';

    public const CACHE_TTL = 86400;

    public static function memberIds(int|string|null $circleId): array
    {
        if (! is_numeric($circleId) || (int) $circleId < 1) {
            return [];
        }

        return Cache::remember(self::MEMBERS_KEY.(int) $circleId, self::CACHE_TTL, function () use ($circleId) {
            return CircleProfile::query()
                ->where('circle_id', (int) $circleId)
                ->orderBy('id')
                ->limit(Circle::MAX_MEMBERS)
                ->pluck('profile_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        });
    }

    public static function isMember(int|string|null $circleId, int|string|null $profileId): bool
    {
        return is_numeric($profileId) && in_array((int) $profileId, self::memberIds($circleId), true);
    }

    public static function forget(int|string|null $circleId): void
    {
        if (is_numeric($circleId)) {
            Cache::forget(self::MEMBERS_KEY.(int) $circleId);
        }
    }
}
