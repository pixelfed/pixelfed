<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\UserDomainBlock;
use App\Models\UserFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class UserFilterService
{
    const USER_MUTES_KEY = 'pf:services:mutes:ids:';

    const USER_BLOCKS_KEY = 'pf:services:blocks:ids:';

    const USER_DOMAIN_KEY = 'pf:services:domain-blocks:ids:';

    const BLOCKED_BY_KEY = 'pf:services:blocked-by:ids:';

    const BLOCKED_BY_TTL = 600;

    const EMPTY_SENTINEL = '-1';

    const FILTER_TTL = 2592000;

    public static function mutes(int $profile_id)
    {
        return self::getFilterIds($profile_id, 'mute', self::USER_MUTES_KEY);
    }

    public static function blocks(int $profile_id)
    {
        return self::getFilterIds($profile_id, 'block', self::USER_BLOCKS_KEY);
    }

    protected static function getFilterIds(int $profile_id, string $type, string $keyPrefix)
    {
        $key = $keyPrefix.$profile_id;

        $ids = Redis::zrevrange($key, 0, -1);
        if (! empty($ids)) {
            Redis::expire($key, self::FILTER_TTL);

            return array_values(array_filter($ids, fn ($id): bool => $id !== self::EMPTY_SENTINEL));
        }

        Cache::forget($key.':cached-v0');

        $ids = UserFilter::where(function ($q) {
            $q->where('filterable_type', Profile::class)
                ->orWhere('filterable_type', 'App\Profile');
        })
            ->whereFilterType($type)
            ->whereUserId($profile_id)
            ->pluck('filterable_id')
            ->map(fn ($id) => AccountService::get($id, true)['id'] ?? false)
            ->filter()
            ->values()
            ->toArray();

        if (empty($ids)) {
            Redis::zadd($key, 0, self::EMPTY_SENTINEL);
        } else {
            foreach ($ids as $id) {
                Redis::zadd($key, (int) $id, (int) $id);
            }
        }
        Redis::expire($key, self::FILTER_TTL);

        return $ids;
    }

    protected static function addToFilter(string $key, int $filterable_id)
    {
        Redis::zadd($key, $filterable_id, $filterable_id);
        Redis::zrem($key, self::EMPTY_SENTINEL);
        Redis::expire($key, self::FILTER_TTL);
    }

    protected static function removeFromFilter(string $key, $filterable_id)
    {
        Redis::zrem($key, $filterable_id);
        if (Redis::zcard($key) === 0) {
            Redis::zadd($key, 0, self::EMPTY_SENTINEL);
        }
        Redis::expire($key, self::FILTER_TTL);
    }

    public static function filters(int $profile_id)
    {
        return array_unique(array_merge(self::mutes($profile_id), self::blocks($profile_id)));
    }

    public static function blockedBy(int $profile_id): array
    {
        return Cache::remember(self::BLOCKED_BY_KEY.$profile_id, self::BLOCKED_BY_TTL, fn (): array => UserFilter::query()
            ->whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereFilterType('block')
            ->whereFilterableId($profile_id)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all());
    }

    public static function isBlockedBy(int $profile_id, int $owner_id): bool
    {
        return $profile_id !== $owner_id && in_array($owner_id, self::blockedBy($profile_id), true);
    }

    public static function excluded(int $profile_id): array
    {
        return array_values(array_unique([
            ...array_map('intval', self::filters($profile_id)),
            ...self::blockedBy($profile_id),
        ]));
    }

    /**
     * Profile ids that should be excluded from profile search results for the
     * given profile: everyone who has blocked this profile, plus the profile
     * itself. Returned as a collection so callers can use whereNotIn().
     *
     * @return Collection<int, int>
     */
    public static function searchExcludedProfileIds(int $profile_id)
    {
        return UserFilter::whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereFilterType('block')
            ->whereFilterableId($profile_id)
            ->pluck('user_id')
            ->push($profile_id);
    }

    public static function mute(int $profile_id, int $muted_id)
    {
        if ($profile_id === $muted_id) {
            return false;
        }
        $key = self::USER_MUTES_KEY.$profile_id;
        $exists = in_array($muted_id, self::mutes($profile_id));
        if (! $exists) {
            self::addToFilter($key, $muted_id);
        }

        return true;
    }

    public static function unmute(int $profile_id, int|string $muted_id)
    {
        $muted_id = (string) $muted_id;

        if ($profile_id == $muted_id) {
            return false;
        }
        $key = self::USER_MUTES_KEY.$profile_id;
        $exists = in_array($muted_id, self::mutes($profile_id));
        if ($exists) {
            self::removeFromFilter($key, $muted_id);
        }

        return true;
    }

    public static function block(int $profile_id, int $blocked_id)
    {
        if ($profile_id === $blocked_id) {
            return false;
        }
        $key = self::USER_BLOCKS_KEY.$profile_id;
        $exists = in_array($blocked_id, self::blocks($profile_id));
        if (! $exists) {
            self::addToFilter($key, $blocked_id);
        }
        Cache::forget(self::BLOCKED_BY_KEY.$blocked_id);

        return true;
    }

    public static function unblock(int $profile_id, int|string $blocked_id)
    {
        $blocked_id = (string) $blocked_id;

        if ($profile_id == $blocked_id) {
            return false;
        }
        $key = self::USER_BLOCKS_KEY.$profile_id;
        $exists = in_array($blocked_id, self::blocks($profile_id));
        if ($exists) {
            self::removeFromFilter($key, $blocked_id);
        }
        Cache::forget(self::BLOCKED_BY_KEY.$blocked_id);

        return $exists;
    }

    public static function blockCount(int $profile_id): int
    {
        return count(self::blocks($profile_id));
    }

    public static function muteCount(int $profile_id): int
    {
        return count(self::mutes($profile_id));
    }

    public static function domainBlocks($pid, $purge = false)
    {
        if ($purge) {
            Cache::forget(self::USER_DOMAIN_KEY.$pid);
        }

        return Cache::remember(
            self::USER_DOMAIN_KEY.$pid,
            21600,
            function () use ($pid) {
                return UserDomainBlock::whereProfileId($pid)->pluck('domain')->toArray();
            }
        );
    }
}
