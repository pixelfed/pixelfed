<?php

namespace App\Services;

use App\Jobs\DiscoverPipeline\BuildDiscoverForYou;
use App\Models\DiscoverFeedback;
use App\Models\Status;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoverPersonalService
{
    public const string CACHE_PREFIX = 'pf:discover:for-you:v1:';

    public const int CACHE_TTL = 86400;

    public const int STALE_AFTER = 21600;

    public const int LEARNING_STALE_AFTER = 1800;

    public const int MIN_SIGNALS = 5;

    public const int SIGNAL_DAYS = 90;

    public const int SIGNAL_LIMIT = 200;

    public const int HALF_LIFE_DAYS = 30;

    public const int PEER_SEEDS = 100;

    public const int PEER_ROWS = 5000;

    public const int PEERS = 200;

    public const int HIDE_LIMIT = 200;

    public const int PERSONAL_RUN = 3;

    public const float TAG_WEIGHT = 0.45;

    public const float PEER_WEIGHT = 0.35;

    public const float POPULAR_WEIGHT = 0.2;

    public const float HIDE_PENALTY = 0.5;

    public const float HIDES_FOR_FULL_PENALTY = 3.0;

    public const array SIGNAL_WEIGHTS = [
        'like' => 1.0,
        'bookmark' => 1.5,
        'collect' => 3.0,
    ];

    /**
     * @return array{built_at: int, signals: int, ids: list<int>}|null
     */
    public static function cached(int $profileId): ?array
    {
        $entry = Cache::get(self::CACHE_PREFIX.$profileId);

        return is_array($entry) && isset($entry['built_at'], $entry['signals'], $entry['ids']) ? $entry : null;
    }

    public static function forget(int $profileId): void
    {
        Cache::forget(self::CACHE_PREFIX.$profileId);
    }

    public static function markStale(int $profileId): void
    {
        $entry = self::cached($profileId);

        if ($entry !== null) {
            $entry['built_at'] = 0;
            Cache::put(self::CACHE_PREFIX.$profileId, $entry, self::CACHE_TTL);
        }
    }

    public static function isPersonal(int $profileId): bool
    {
        $entry = self::cached($profileId);

        return $entry !== null && $entry['signals'] >= self::MIN_SIGNALS && $entry['ids'] !== [];
    }

    /**
     * @param  array{built_at: int, signals: int}  $entry
     */
    public static function stale(array $entry, ?Carbon $now = null): bool
    {
        $age = ($now ?? Carbon::now())->getTimestamp() - $entry['built_at'];

        return $age >= ($entry['signals'] >= self::MIN_SIGNALS ? self::STALE_AFTER : self::LEARNING_STALE_AFTER);
    }

    /**
     * @return array{built_at: int, signals: int, ids: list<int>}|null
     */
    public static function touch(int $profileId): ?array
    {
        $entry = self::cached($profileId);

        if ($entry === null || self::stale($entry)) {
            BuildDiscoverForYou::dispatch($profileId)->onQueue('low');

            return self::cached($profileId) ?? $entry;
        }

        return $entry;
    }

    /**
     * @return array{built_at: int, signals: int, ids: list<int>}|null
     */
    public static function forYou(int $profileId): ?array
    {
        $entry = self::touch($profileId);

        return $entry !== null && $entry['ids'] !== [] ? $entry : null;
    }

    /**
     * @return array{built_at: int, signals: int, ids: list<int>}
     */
    public static function build(int $profileId, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $lists = DiscoverRankingService::lists();

        if ($lists['built_at'] === 0) {
            return self::cached($profileId) ?? ['built_at' => 0, 'signals' => 0, 'ids' => []];
        }

        $signals = self::signals($profileId, self::since($profileId, $now), $now);
        $hidden = self::hiddenTags($profileId);
        $learned = count($signals) >= self::MIN_SIGNALS;
        $ids = $learned || $hidden !== []
            ? array_slice(self::rank($profileId, $lists['for_you'], $lists['tags'], $signals, $hidden, $learned), 0, DiscoverRankingService::LIST_SIZE)
            : [];

        $entry = [
            'built_at' => $now->getTimestamp(),
            'signals' => count($signals),
            'ids' => $ids,
        ];

        Cache::put(self::CACHE_PREFIX.$profileId, $entry, self::CACHE_TTL);

        if ($learned && $ids !== []) {
            DiscoverFeedService::markPersonal($profileId);
        }

        return $entry;
    }

    public static function since(int $profileId, Carbon $now): Carbon
    {
        $since = $now->copy()->subDays(self::SIGNAL_DAYS);
        $reset = DiscoverFeedService::settings($profileId)->reset_at;

        return $reset && $reset->gt($since) ? Carbon::instance($reset) : $since;
    }

    /**
     * @return array<int, float>
     */
    public static function signals(int $profileId, Carbon $since, Carbon $now): array
    {
        $sources = [
            'like' => DB::table('likes')
                ->where('profile_id', $profileId)
                ->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('is_comment')->orWhere('is_comment', false))
                ->where('created_at', '>', $since)
                ->orderByDesc('id')
                ->limit(self::SIGNAL_LIMIT)
                ->get(['status_id', 'created_at']),
            'bookmark' => DB::table('bookmarks')
                ->where('profile_id', $profileId)
                ->where('created_at', '>', $since)
                ->orderByDesc('id')
                ->limit(self::SIGNAL_LIMIT)
                ->get(['status_id', 'created_at']),
            'collect' => DB::table('collection_items')
                ->join('collections', 'collections.id', '=', 'collection_items.collection_id')
                ->where('collections.profile_id', $profileId)
                ->whereIn('collection_items.object_type', [Status::class, 'App\\Status'])
                ->where('collection_items.created_at', '>', $since)
                ->orderByDesc('collection_items.id')
                ->limit(self::SIGNAL_LIMIT)
                ->get(['collection_items.object_id as status_id', 'collection_items.created_at']),
        ];

        $signals = [];

        foreach ($sources as $kind => $rows) {
            foreach ($rows as $row) {
                $days = max(0, $now->getTimestamp() - Carbon::parse($row->created_at)->getTimestamp()) / 86400;
                $id = (int) $row->status_id;
                $signals[$id] = ($signals[$id] ?? 0.0) + self::SIGNAL_WEIGHTS[$kind] * pow(0.5, $days / self::HALF_LIFE_DAYS);
            }
        }

        if ($signals === []) {
            return [];
        }

        foreach (array_chunk(array_keys($signals), 1000) as $chunk) {
            foreach (DB::table('statuses')->whereIn('id', $chunk)->where('profile_id', $profileId)->pluck('id') as $own) {
                unset($signals[(int) $own]);
            }
        }

        return $signals;
    }

    /**
     * @return array<int, float>
     */
    public static function hiddenTags(int $profileId): array
    {
        $ids = DiscoverFeedback::query()
            ->where('profile_id', $profileId)
            ->where('kind', DiscoverFeedback::KIND_POST)
            ->orderByDesc('id')
            ->limit(self::HIDE_LIMIT)
            ->pluck('target_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            return [];
        }

        $tags = [];

        foreach (DB::table('status_hashtags')->whereIn('status_id', $ids)->pluck('hashtag_id') as $tag) {
            $tags[(int) $tag] = ($tags[(int) $tag] ?? 0.0) + 1.0;
        }

        return $tags;
    }

    /**
     * @param  array<int, float>  $signals
     * @param  array<int, list<int>>  $tagsOf
     * @return array<int, float>
     */
    public static function tagWeights(array $signals, array $tagsOf, int $poolSize): array
    {
        $raw = [];

        foreach (array_chunk(array_keys($signals), 1000) as $chunk) {
            foreach (DB::table('status_hashtags')->whereIn('status_id', $chunk)->get(['status_id', 'hashtag_id']) as $row) {
                $tag = (int) $row->hashtag_id;
                $raw[$tag] = ($raw[$tag] ?? 0.0) + $signals[(int) $row->status_id];
            }
        }

        $frequency = [];

        foreach ($tagsOf as $tags) {
            foreach ($tags as $tag) {
                $frequency[$tag] = ($frequency[$tag] ?? 0) + 1;
            }
        }

        $total = max(1, $poolSize, count($tagsOf));
        $weights = [];

        foreach ($raw as $tag => $weight) {
            if (isset($frequency[$tag])) {
                $weights[$tag] = $weight * log(1 + $total / $frequency[$tag]);
            }
        }

        $max = $weights === [] ? 0.0 : max($weights);

        return $max > 0 ? array_map(fn (float $weight) => $weight / $max, $weights) : [];
    }

    /**
     * @param  array<int, float>  $signals
     * @param  list<int>  $pool
     * @return array<int, float>
     */
    public static function peers(int $profileId, array $signals, array $pool): array
    {
        arsort($signals);
        $seeds = array_slice(array_keys($signals), 0, self::PEER_SEEDS);

        if ($seeds === [] || $pool === []) {
            return [];
        }

        $overlap = [];

        $likers = DB::table('likes')
            ->whereIn('status_id', $seeds)
            ->where('profile_id', '!=', $profileId)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->limit(self::PEER_ROWS)
            ->pluck('profile_id');

        foreach ($likers as $peer) {
            $overlap[(int) $peer] = ($overlap[(int) $peer] ?? 0) + 1;
        }

        if ($overlap === []) {
            return [];
        }

        arsort($overlap);
        $overlap = array_slice($overlap, 0, self::PEERS, true);
        $scores = [];

        foreach (array_chunk($pool, 500) as $chunk) {
            $rows = DB::table('likes')
                ->whereIn('profile_id', array_keys($overlap))
                ->whereIn('status_id', $chunk)
                ->whereNull('deleted_at')
                ->get(['profile_id', 'status_id']);

            foreach ($rows as $row) {
                $id = (int) $row->status_id;
                $scores[$id] = ($scores[$id] ?? 0.0) + $overlap[(int) $row->profile_id];
            }
        }

        $max = $scores === [] ? 0.0 : max($scores);

        return $max > 0 ? array_map(fn (float $score) => $score / $max, $scores) : [];
    }

    /**
     * @param  list<int>  $pool
     * @param  array<int, list<int>>  $tagsOf
     * @param  array<int, float>  $signals
     * @param  array<int, float>  $hidden
     * @return list<int>
     */
    public static function rank(int $profileId, array $pool, array $tagsOf, array $signals, array $hidden, bool $learned): array
    {
        $tagWeights = $learned ? self::tagWeights($signals, $tagsOf, count($pool)) : [];
        $peers = $learned ? self::peers($profileId, $signals, $pool) : [];
        $total = count($pool);
        $picked = [];
        $popular = [];

        foreach ($pool as $position => $id) {
            if (isset($signals[$id])) {
                continue;
            }

            $tags = $tagsOf[$id] ?? [];
            $rank = $total > 1 ? 1 - $position / ($total - 1) : 1.0;
            $factor = 1 - self::HIDE_PENALTY * self::penalty($tags, $hidden);
            $personal = self::TAG_WEIGHT * self::affinity($tags, $tagWeights) + self::PEER_WEIGHT * ($peers[$id] ?? 0.0);

            if ($personal > 0) {
                $picked[$id] = ($personal + self::POPULAR_WEIGHT * $rank) * $factor;
            } else {
                $popular[$id] = $rank * $factor;
            }
        }

        arsort($picked);
        arsort($popular);

        return self::mix(array_keys($picked), array_keys($popular));
    }

    /**
     * @param  list<int>  $picked
     * @param  list<int>  $popular
     * @return list<int>
     */
    public static function mix(array $picked, array $popular): array
    {
        $out = [];
        $p = 0;
        $q = 0;
        $pickedCount = count($picked);
        $popularCount = count($popular);

        while ($p < $pickedCount || $q < $popularCount) {
            for ($run = 0; $run < self::PERSONAL_RUN && $p < $pickedCount; $run++) {
                $out[] = $picked[$p++];
            }

            if ($q < $popularCount) {
                $out[] = $popular[$q++];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $tags
     * @param  array<int, float>  $weights
     */
    protected static function affinity(array $tags, array $weights): float
    {
        $sum = 0.0;

        foreach ($tags as $tag) {
            $sum += $weights[$tag] ?? 0.0;
        }

        return min(1.0, $sum);
    }

    /**
     * @param  list<int>  $tags
     * @param  array<int, float>  $hidden
     */
    protected static function penalty(array $tags, array $hidden): float
    {
        $most = 0.0;

        foreach ($tags as $tag) {
            $most = max($most, $hidden[$tag] ?? 0.0);
        }

        return min(1.0, $most / self::HIDES_FOR_FULL_PENALTY);
    }
}
