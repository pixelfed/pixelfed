<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SuggestionDismissalService
{
    public const DAYS = 365;

    public const CACHE_KEY = 'pf:suggestions:dismissed:v1:';

    public const CACHE_TTL = 3600;

    public static function dismiss(int $profileId, int $targetId): void
    {
        if ($profileId === $targetId) {
            return;
        }

        DB::table('suggestion_dismissals')->upsert(
            [['profile_id' => $profileId, 'target_id' => $targetId, 'dismissed_at' => now()]],
            ['profile_id', 'target_id'],
            ['dismissed_at']
        );

        self::forget($profileId);
    }

    public static function ids(int $profileId): array
    {
        return Cache::remember(self::CACHE_KEY.$profileId, self::CACHE_TTL, fn (): array => DB::table('suggestion_dismissals')
            ->where('profile_id', $profileId)
            ->where('dismissed_at', '>', now()->subDays(self::DAYS))
            ->pluck('target_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    public static function prune(): int
    {
        return DB::table('suggestion_dismissals')
            ->where('dismissed_at', '<=', now()->subDays(self::DAYS))
            ->delete();
    }

    public static function purgeProfile(int $profileId): void
    {
        $owners = DB::table('suggestion_dismissals')
            ->where('target_id', $profileId)
            ->pluck('profile_id')
            ->all();

        DB::table('suggestion_dismissals')
            ->where('profile_id', $profileId)
            ->orWhere('target_id', $profileId)
            ->delete();

        foreach ([$profileId, ...$owners] as $owner) {
            self::forget((int) $owner);
        }
    }

    public static function forget(int $profileId): void
    {
        Cache::forget(self::CACHE_KEY.$profileId);
    }
}
