<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OauthAppUsageService
{
    public const PEOPLE_KEY = 'pf:apps:people:';

    public const DAY_KEY = 'pf:apps:day:';

    public const LAST_KEY = 'pf:apps:last';

    public const CLIENT_KEY = 'pf:apps:client:';

    public const SEEN_KEY = 'pf:apps:seen:';

    public const STORED_KEY = 'pf:apps:stored:';

    public const WEEK_KEY = 'pf:apps:week:v1';

    public const SESSIONS_KEY = 'pf:apps:sessions:v1';

    private const TTL = 691200;

    public static function touch(int $clientId, int $userId): void
    {
        try {
            if (! Cache::add(self::SEEN_KEY.$clientId.':'.$userId, 1, 3600)) {
                return;
            }

            $appId = self::appFor($clientId);

            if (! $appId) {
                return;
            }

            $redis = Redis::connection();
            $day = now()->format('Ymd');
            $people = self::PEOPLE_KEY.$day.':'.$appId;

            $redis->pfadd($people, [(string) $userId]);
            $redis->expire($people, self::TTL);
            $redis->sadd(self::DAY_KEY.$day, (string) $appId);
            $redis->expire(self::DAY_KEY.$day, self::TTL);
            $redis->hset(self::LAST_KEY, (string) $appId, (string) now()->timestamp);

            if (Cache::add(self::STORED_KEY.$appId, 1, 3600)) {
                DB::table('oauth_apps')->where('id', $appId)->update(['last_used_at' => now()]);
            }
        } catch (Throwable) {
        }
    }

    public static function appFor(int $clientId): ?int
    {
        $appId = (int) Cache::remember(self::CLIENT_KEY.$clientId, 86400, fn () => (int) DB::table('oauth_clients')->where('id', $clientId)->value('app_id'));

        return $appId > 0 ? $appId : null;
    }

    /**
     * @return array<int, string>
     */
    private static function days(): array
    {
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $days[] = now()->subDays($i)->format('Ymd');
        }

        return $days;
    }

    /**
     * @return array{people: array<int, int>, active: int}
     */
    public static function week(): array
    {
        return Cache::remember(self::WEEK_KEY, 600, function () {
            try {
                $redis = Redis::connection();
                $days = self::days();
                $ids = $redis->sunion(array_map(fn (string $day) => self::DAY_KEY.$day, $days));
                $ids = array_slice(array_values(array_unique(array_map('intval', is_array($ids) ? $ids : []))), 0, 5000);
                $people = [];

                foreach ($ids as $id) {
                    $count = (int) $redis->pfcount(array_map(fn (string $day) => self::PEOPLE_KEY.$day.':'.$id, $days));

                    if ($count > 0) {
                        $people[$id] = $count;
                    }
                }

                arsort($people);

                return ['people' => $people, 'active' => count($people)];
            } catch (Throwable) {
                return ['people' => [], 'active' => 0];
            }
        });
    }

    /**
     * @param  array<int, int>  $appIds
     * @return array<int, int>
     */
    public static function lastUsed(array $appIds): array
    {
        if ($appIds === []) {
            return [];
        }

        try {
            $values = Redis::connection()->hmget(self::LAST_KEY, array_map('strval', $appIds));
        } catch (Throwable) {
            return [];
        }

        if (! is_array($values)) {
            return [];
        }

        $list = array_is_list($values) && count($values) === count($appIds);
        $out = [];

        foreach (array_values($appIds) as $i => $id) {
            $value = $list ? ($values[$i] ?? null) : ($values[(string) $id] ?? null);

            if ($value) {
                $out[$id] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * @return array{sessions: int, at: string}|null
     */
    public static function sessions(): ?array
    {
        $value = Cache::get(self::SESSIONS_KEY);

        return is_array($value) && isset($value['sessions'], $value['at']) ? ['sessions' => (int) $value['sessions'], 'at' => (string) $value['at']] : null;
    }

    public static function forget(int $appId): void
    {
        try {
            Redis::connection()->hdel(self::LAST_KEY, (string) $appId);
        } catch (Throwable) {
        }

        Cache::forget(self::WEEK_KEY);
    }
}
