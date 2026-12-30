<?php

namespace App\Services;

use App\Models\Status;
use App\Services\Concerns\SortedSetTimeline;
use App\Services\Federation\FederationPolicy;
use Illuminate\Support\Facades\Redis;

class NetworkTimelineService
{
    use SortedSetTimeline;

    const CACHE_KEY = 'pf:services:timeline:v2:network';

    const EMPTY_WARM_INTERVAL = 3600;

    public static function get($start = 0, $stop = 10)
    {
        return self::setGet(self::CACHE_KEY, $start, $stop);
    }

    public static function shouldWarmEmpty(): bool
    {
        return self::setShouldWarmEmpty(self::CACHE_KEY);
    }

    public static function markEmptyWarmed(): void
    {
        self::setMarkEmptyWarmed(self::CACHE_KEY, self::EMPTY_WARM_INTERVAL);
    }

    public static function clearEmptyWarmed(): void
    {
        self::setClearEmptyWarmed(self::CACHE_KEY);
    }

    public static function getRankedMaxId($start = null, $limit = 10)
    {
        return self::setRankedMaxId(self::CACHE_KEY, $start, $limit);
    }

    public static function getRankedMaxIdOrRecent($start = null, $limit = 10)
    {
        return self::setRankedMaxIdOrRecent(self::CACHE_KEY, $start, $limit);
    }

    public static function getRankedMinId($end = null, $limit = 10)
    {
        return self::setRankedMinId(self::CACHE_KEY, $end, $limit);
    }

    public static function add($val)
    {
        return self::setAdd(self::CACHE_KEY, $val, self::feedLimit());
    }

    public static function statusScore($statusId)
    {
        return self::scoreForStatus($statusId);
    }

    public static function rem($val)
    {
        return self::setRem(self::CACHE_KEY, $val);
    }

    public static function del($val)
    {
        return self::rem($val);
    }

    public static function count()
    {
        return self::setCount(self::CACHE_KEY);
    }

    public static function deleteByProfileId($profileId)
    {
        self::setDeleteByProfileId(self::CACHE_KEY, $profileId);
    }

    const FEED_LIMIT = 100;

    protected static function feedLimit(): int
    {
        $configured = config('instance.timeline.network.cache_dropoff');

        // A blank or non-numeric INSTANCE_NETWORK_TIMELINE_CACHE_DROPOFF casts
        // to 0, which turns the trim into "remove everything" and leaves the
        // network timeline permanently empty. Fall back to the documented
        // default rather than letting the cap reach zero.
        if (! is_numeric($configured) || (int) $configured < 1) {
            return self::FEED_LIMIT;
        }

        return (int) $configured;
    }

    public static function warmCache($force = false, $limit = null)
    {
        $limit = ((int) $limit) > 0 ? (int) $limit : self::feedLimit();

        if (self::count() == 0 || $force == true) {
            $hideNsfw = config('instance.hide_nsfw_on_public_feeds');
            Redis::del(self::CACHE_KEY);
            $filteredDomains = collect(FederationPolicy::bannedDomains())
                ->merge(InstanceService::getUnlistedDomains())
                ->unique()
                ->values()
                ->toArray();
            $ids = Status::whereNotNull('uri')
                ->whereScope('public')
                ->when($hideNsfw, function ($q, $hideNsfw) {
                    return $q->where('is_nsfw', false);
                })
                ->whereNull('in_reply_to_id')
                ->whereNull('reblog_of_id')
                ->where(fn ($query) => QuotePostService::typeOrQuote($query, QuotePostService::FEED_TYPES))
                ->where('created_at', '>', now()->subHours(config('instance.timeline.network.max_hours_old')))
                ->orderByDesc('id')
                ->limit($limit)
                ->pluck('uri', 'id');
            $federates = FederationPolicy::urlGate();
            $ids = $ids->filter(function ($k, $v) use ($filteredDomains, $federates) {
                $domain = parse_url($k, PHP_URL_HOST);

                return ! in_array($domain, $filteredDomains) && $federates($k);
            })->map(function ($k, $v) {
                return $v;
            })->flatten();
            foreach ($ids as $id) {
                self::add($id);
            }

            if ($ids->count() === 0) {
                self::markEmptyWarmed();
            }

            return 1;
        }

        return 0;
    }
}
