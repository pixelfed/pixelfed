<?php

namespace App\Services\Account;

use App\Jobs\ProfilePipeline\RefreshPostCount;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Models\Status;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class AccountStatService
{
    const REFRESH_CACHE_KEY = 'pf:services:accountstats:refresh:daily';

    /**
     * Status types that count toward a profile's status_count.
     *
     * @var array<int, string>
     */
    const COUNTABLE_STATUS_TYPES = [
        'photo',
        'photo:album',
        'video',
        'video:album',
        'photo:video:album',
        RemoteVideo::STATUS_TYPE,
    ];

    const COUNTED_SCOPES = ['public', 'unlisted', 'private'];

    const RECOUNT_DELAY = 5;

    const SKIP_RECOUNT_STATUSES = ['delete', 'deleted'];

    /**
     * Canonical source-of-truth status_count for a profile.
     */
    public static function recalculateStatusCount($pid): int
    {
        return (int) self::countedStatuses()->where('profile_id', $pid)->count();
    }

    public static function countedStatuses(): Builder
    {
        return Status::query()
            ->whereIn('type', self::COUNTABLE_STATUS_TYPES)
            ->whereIn('scope', self::COUNTED_SCOPES)
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id');
    }

    public static function queueStatusCount($pid): void
    {
        RefreshPostCount::dispatch((int) $pid)->delay(now()->addSeconds(self::RECOUNT_DELAY));
    }

    public static function refreshStatusCount($pid): int
    {
        $live = self::recalculateStatusCount($pid);

        $changed = Profile::withTrashed()
            ->whereKey($pid)
            ->where(fn ($query) => $query->whereNull('status_count')->orWhere('status_count', '!=', $live))
            ->update(['status_count' => $live]);

        if ($changed) {
            Cache::forget('profile:status_count:'.$pid);
            AccountService::del($pid);
        }

        return $live;
    }

    public static function refreshLocalStatusCounts(int $firstId, int $lastId, bool $dryRun = false): array
    {
        $cached = Profile::query()
            ->whereBetween('id', [$firstId, $lastId])
            ->whereNull('domain')
            ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', self::SKIP_RECOUNT_STATUSES))
            ->pluck('status_count', 'id');

        if ($cached->isEmpty()) {
            return ['scanned' => 0, 'changed' => 0];
        }

        $live = self::countedStatuses()
            ->whereIn('profile_id', $cached->keys())
            ->selectRaw('profile_id, count(*) as total')
            ->groupBy('profile_id')
            ->pluck('total', 'profile_id');

        $changes = $cached
            ->map(fn ($count, $id) => (int) ($live[$id] ?? 0))
            ->filter(fn ($count, $id) => $cached[$id] === null || (int) $cached[$id] !== $count);

        if (! $dryRun && $changes->isNotEmpty()) {
            $cases = $changes
                ->map(fn ($count, $id) => 'WHEN id = '.(int) $id.' AND status_count '
                    .($cached[$id] === null ? 'IS NULL' : '= '.(int) $cached[$id])
                    .' THEN '.(int) $count)
                ->implode(' ');

            Profile::query()
                ->whereIn('id', $changes->keys())
                ->toBase()
                ->update(['status_count' => DB::raw('CASE '.$cases.' ELSE status_count END')]);

            foreach ($changes->keys() as $id) {
                Cache::forget('profile:status_count:'.$id);
                AccountService::del($id);
            }
        }

        return ['scanned' => $cached->count(), 'changed' => $changes->count()];
    }

    /**
     * Canonical source-of-truth follower count for a profile.
     */
    public static function recalculateFollowerCount($pid): int
    {
        return (int) Follower::whereFollowingId($pid)->count();
    }

    /**
     * Canonical source-of-truth following count for a profile.
     */
    public static function recalculateFollowingCount($pid): int
    {
        return (int) Follower::whereProfileId($pid)->count();
    }

    /**
     * Reconcile a profile's cached count columns against source-of-truth
     * tables. Only writes/clears caches for columns that actually drifted.
     *
     * @param  array<int, string>  $only  Restrict to a subset of
     *                                    ['statuses','followers','following'].
     * @return array<string, array{cached:int,live:int,drifted:bool}>
     *                                                                Per-metric before/after summary.
     */
    public static function reconcileProfileCounts($profile, array $only = ['statuses', 'followers', 'following']): array
    {
        if (! $profile instanceof Profile) {
            $profile = Profile::find($profile);
        }

        if (! $profile) {
            return [];
        }

        $summary = [];
        $changed = false;

        if (in_array('statuses', $only, true)) {
            $cached = (int) $profile->status_count;
            $live = self::recalculateStatusCount($profile->id);
            $drift = $cached !== $live;
            if ($drift) {
                $profile->status_count = $live;
                $changed = true;
            }
            $summary['statuses'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if (in_array('followers', $only, true)) {
            $cached = (int) $profile->followers_count;
            $live = self::recalculateFollowerCount($profile->id);
            $drift = $cached !== $live;
            if ($drift) {
                $profile->followers_count = $live;
                $changed = true;
            }
            $summary['followers'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if (in_array('following', $only, true)) {
            $cached = (int) $profile->following_count;
            $live = self::recalculateFollowingCount($profile->id);
            $drift = $cached !== $live;
            if ($drift) {
                $profile->following_count = $live;
                $changed = true;
            }
            $summary['following'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if ($changed) {
            $profile->save();

            Cache::forget('profile:status_count:'.$profile->id);
            Cache::forget('profile:follower_count:'.$profile->id);
            Cache::forget('profile:following_count:'.$profile->id);
            AccountService::del($profile->id);
        }

        return $summary;
    }

    public static function incrementPostCount($pid)
    {
        return Redis::zadd(self::REFRESH_CACHE_KEY, $pid, $pid);
    }

    public static function decrementPostCount($pid)
    {
        return Redis::zadd(self::REFRESH_CACHE_KEY, $pid, $pid);
    }

    public static function removeFromPostCount($pid)
    {
        return Redis::zrem(self::REFRESH_CACHE_KEY, $pid);
    }

    public static function getAllPostCountIncr($limit = -1)
    {
        return Redis::zrange(self::REFRESH_CACHE_KEY, 0, $limit);
    }

    public static function getPostCountChunk($lastId, $count)
    {
        return Redis::zrangebyscore(
            self::REFRESH_CACHE_KEY,
            '('.$lastId,
            '+inf',
            ['limit' => [0, $count]]
        );
    }
}
