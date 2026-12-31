<?php

namespace App\Services;

use App\Jobs\DiscoverPipeline\RankDiscover;
use App\Models\DiscoverCategory;
use App\Models\DiscoverRemoval;
use App\Models\Status;
use App\Services\Federation\FederationPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoverRankingService
{
    public const string CACHE_KEY = 'pf:discover:lists:v2';

    public const int CACHE_TTL = 7200;

    public const int CANDIDATES = 5000;

    public const int CATEGORY_PAGE = 1000;

    public const int POOL_SIZE = 1000;

    public const int LIST_SIZE = 300;

    public const int TRENDING_DAYS = 7;

    public const float GRAVITY = 1.3;

    public const int TAGS_PER_POST = 8;

    public const array WEIGHTS = [
        'likes' => 1.0,
        'shares' => 2.0,
        'comments' => 1.0,
        'bookmarks' => 1.5,
        'collects' => 3.0,
    ];

    public const array PHOTO_TYPES = ['photo', 'photo:album'];

    /**
     * @return array{built_at: int, for_you: list<int>, trending: list<int>, categories: array<string, list<int>>, authors: array<int, int>, tags: array<int, list<int>>}
     */
    public static function lists(): array
    {
        $lists = self::cached();

        if ($lists !== null) {
            return $lists;
        }

        RankDiscover::dispatch()->onQueue('low');

        return self::cached() ?? [
            'built_at' => 0,
            'for_you' => [],
            'trending' => [],
            'categories' => [],
            'authors' => [],
            'tags' => [],
        ];
    }

    /**
     * @return array{built_at: int, for_you: list<int>, trending: list<int>, categories: array<string, list<int>>, authors: array<int, int>, tags: array<int, list<int>>}
     */
    public static function rebuild(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $days = self::windowDays();
        $authors = [];
        $rows = self::withEngagement(self::baseQuery($days, $now)->orderByDesc('statuses.id')->limit(self::CANDIDATES)->get());
        $forYou = self::rank($rows, $now, true, self::POOL_SIZE);
        $trending = self::rank(
            $rows->filter(fn (object $row) => Carbon::parse($row->created_at)->gte($now->copy()->subDays(self::TRENDING_DAYS)) && $row->engagement > 0),
            $now,
            false,
            self::LIST_SIZE
        );
        self::remember($authors, $rows, [...$forYou, ...$trending]);

        $lists = [
            'built_at' => $now->getTimestamp(),
            'for_you' => $forYou,
            'trending' => $trending,
            'categories' => self::categories($days, $now, $authors),
            'authors' => $authors,
            'tags' => self::tagsFor($forYou),
        ];

        Cache::put(self::CACHE_KEY, $lists, self::CACHE_TTL);

        return $lists;
    }

    /**
     * @return array{built_at: int, for_you: list<int>, trending: list<int>, categories: array<string, list<int>>, authors: array<int, int>, tags: array<int, list<int>>}|null
     */
    public static function cached(): ?array
    {
        $lists = Cache::get(self::CACHE_KEY);

        return is_array($lists) && isset($lists['built_at']) ? $lists : null;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function windowDays(): int
    {
        return max(1, min(90, (int) (config_cache('pixelfed.discover.window_days') ?: 14)));
    }

    public static function includesRemote(): bool
    {
        return (bool) config_cache('pixelfed.discover.remote');
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    public static function activeCategories(): array
    {
        $lists = self::lists();

        return DiscoverCategory::query()
            ->where('active', true)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>', Carbon::now()))
            ->orderBy('order')
            ->orderBy('id')
            ->get(['slug', 'name'])
            ->filter(fn (DiscoverCategory $category) => ! empty($lists['categories'][$category->slug]))
            ->map(fn (DiscoverCategory $category) => ['slug' => (string) $category->slug, 'name' => (string) ($category->name ?: $category->slug)])
            ->values()
            ->all();
    }

    public static function baseQuery(int $days, ?Carbon $now = null): Builder
    {
        $now ??= Carbon::now();

        $query = DB::table('statuses')
            ->join('profiles', 'profiles.id', '=', 'statuses.profile_id')
            ->select([
                'statuses.id',
                'statuses.profile_id',
                'statuses.likes_count',
                'statuses.reblogs_count',
                'statuses.reply_count',
                'statuses.created_at',
            ])
            ->where('statuses.id', '>', SnowflakeService::byDate($now->copy()->subDays($days)))
            ->whereIn('statuses.type', CollectionService::COLLECTIBLE_TYPES)
            ->where('statuses.scope', 'public')
            ->where('statuses.visibility', 'public')
            ->where('statuses.is_nsfw', false)
            ->where(fn ($q) => $q->whereNull('statuses.cw_summary')->orWhere('statuses.cw_summary', ''))
            ->whereNull('statuses.in_reply_to_id')
            ->whereNull('statuses.reblog_of_id')
            ->whereNull('statuses.deleted_at')
            ->whereNull('profiles.status')
            ->whereNull('profiles.deleted_at')
            ->where('profiles.is_private', false)
            ->whereNull('profiles.moved_to_profile_id')
            ->where(fn ($q) => MemberRoleService::excludeFrom($q, 'discover', 'statuses.profile_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('discover_removals')
                ->where('discover_removals.kind', DiscoverRemoval::KIND_POST)
                ->whereColumn('discover_removals.target_id', 'statuses.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('discover_removals')
                ->where('discover_removals.kind', DiscoverRemoval::KIND_ACCOUNT)
                ->whereColumn('discover_removals.target_id', 'statuses.profile_id'));

        if (self::includesRemote()) {
            FederationPolicy::scope($query, 'profiles.domain');
        } else {
            $query->whereNull('statuses.uri');
        }

        return $query;
    }

    public static function score(object $row, Carbon $now, bool $decay): float
    {
        if (! $decay) {
            return (float) $row->engagement;
        }

        $hours = max(0.0, $now->getTimestamp() - Carbon::parse($row->created_at)->getTimestamp()) / 3600;

        return ($row->engagement + 1) / pow($hours + 2, self::GRAVITY);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<int>
     */
    public static function rank(Collection $rows, Carbon $now, bool $decay, int $limit): array
    {
        $best = [];

        foreach ($rows as $row) {
            $score = self::score($row, $now, $decay);
            $author = (int) $row->profile_id;

            if (! isset($best[$author]) || $score > $best[$author]['score'] || ($score === $best[$author]['score'] && (int) $row->id > $best[$author]['id'])) {
                $best[$author] = ['id' => (int) $row->id, 'score' => $score];
            }
        }

        usort($best, fn (array $a, array $b) => $b['score'] <=> $a['score'] ?: $b['id'] <=> $a['id']);

        return array_map(fn (array $entry) => $entry['id'], array_slice($best, 0, $limit));
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    public static function withEngagement(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $bookmarks = [];
        $collects = [];

        foreach ($rows->pluck('id')->chunk(1000) as $chunk) {
            $ids = $chunk->values()->all();

            foreach (DB::table('bookmarks')->whereIn('status_id', $ids)->groupBy('status_id')->selectRaw('status_id, count(*) as total')->get() as $row) {
                $bookmarks[(int) $row->status_id] = (int) $row->total;
            }

            foreach (DB::table('collection_items')->where('object_type', Status::class)->whereIn('object_id', $ids)->groupBy('object_id')->selectRaw('object_id, count(*) as total')->get() as $row) {
                $collects[(int) $row->object_id] = (int) $row->total;
            }
        }

        return $rows->map(function (object $row) use ($bookmarks, $collects) {
            $id = (int) $row->id;
            $row->engagement = self::WEIGHTS['likes'] * (int) $row->likes_count
                + self::WEIGHTS['shares'] * (int) $row->reblogs_count
                + self::WEIGHTS['comments'] * (int) ($row->reply_count ?? 0)
                + self::WEIGHTS['bookmarks'] * ($bookmarks[$id] ?? 0)
                + self::WEIGHTS['collects'] * ($collects[$id] ?? 0);

            return $row;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<int>>
     */
    public static function tagsFor(array $ids): array
    {
        $tags = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('status_hashtags')->whereIn('status_id', $chunk)->orderBy('id')->get(['status_id', 'hashtag_id']) as $row) {
                $id = (int) $row->status_id;

                if (count($tags[$id] ?? []) < self::TAGS_PER_POST) {
                    $tags[$id][] = (int) $row->hashtag_id;
                }
            }
        }

        return $tags;
    }

    /**
     * @param  array<int, int>  $authors
     * @param  Collection<int, object>  $rows
     * @param  list<int>  $ids
     */
    protected static function remember(array &$authors, Collection $rows, array $ids): void
    {
        $map = $rows->pluck('profile_id', 'id');

        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $authors[$id] = (int) $map[$id];
            }
        }
    }

    /**
     * @param  array<int, int>  $authors
     * @return array<string, list<int>>
     */
    protected static function categories(int $days, Carbon $now, array &$authors): array
    {
        $out = [];

        $categories = DiscoverCategory::query()
            ->with('items')
            ->where('active', true)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>', $now))
            ->get();

        foreach ($categories as $category) {
            $tags = $category->items->pluck('hashtag_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            if ($tags === []) {
                continue;
            }

            $rows = self::withEngagement(self::tagged($tags, (bool) $category->photos_only, $days, $now));
            $ranked = self::rank($rows, $now, true, self::LIST_SIZE);
            self::remember($authors, $rows, $ranked);

            if ($ranked !== []) {
                $out[(string) $category->slug] = $ranked;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $tags
     * @return Collection<int, object>
     */
    protected static function tagged(array $tags, bool $photosOnly, int $days, Carbon $now): Collection
    {
        $since = SnowflakeService::byDate($now->copy()->subDays($days));
        $rows = collect();
        $cursor = null;

        do {
            $ids = DB::table('status_hashtags')
                ->whereIn('hashtag_id', $tags)
                ->where('status_id', '>', $since)
                ->when($cursor !== null, fn ($q) => $q->where('status_id', '<', $cursor))
                ->orderByDesc('status_id')
                ->limit(self::CATEGORY_PAGE)
                ->pluck('status_id');

            if ($ids->isEmpty()) {
                break;
            }

            $cursor = $ids->last();
            $query = self::baseQuery($days, $now)->whereIn('statuses.id', $ids->unique()->values()->all());

            if ($photosOnly) {
                $query->whereIn('statuses.type', self::PHOTO_TYPES);
            }

            $rows = $rows->concat($query->get());
        } while ($ids->count() === self::CATEGORY_PAGE && $rows->count() < self::CANDIDATES);

        return $rows->sortByDesc(fn (object $row) => (int) $row->id)->take(self::CANDIDATES)->values();
    }
}
