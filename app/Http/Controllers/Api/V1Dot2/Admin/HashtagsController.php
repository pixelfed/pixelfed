<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Hashtag;
use App\Services\SnowflakeService;
use App\Services\TrendingHashtagService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class HashtagsController extends AdminApiController
{
    public const FILTERS = ['all', 'trending', 'kept', 'sensitive', 'hidden'];

    public const SORTS = ['posts', 'newest', 'name'];

    private const PER_PAGE = 25;

    private const STATS_KEY = 'pf:admin:hashtags:stats:v1';

    private const WEEK_KEY = 'pf:admin:hashtags:week:v1:';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'hashtags');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $sort = $data['sort'] ?? 'posts';
        $page = (int) ($data['page'] ?? 1);
        $q = mb_strtolower(ltrim(trim((string) ($data['q'] ?? '')), '#'));

        $query = $this->filtered(Hashtag::query(), $filter)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('slug', 'like', $this->escape($q).'%')->orWhere('name', 'like', $this->escape($q).'%')));

        match ($sort) {
            'newest' => $query->orderByDesc('id'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('cached_count')->orderByDesc('id'),
        };

        $tags = $query->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();
        $hasMore = $tags->count() > self::PER_PAGE;
        $tags = $tags->take(self::PER_PAGE);
        $week = $this->week($tags->pluck('id')->all());

        return $this->json([
            'data' => $tags->map(fn (Hashtag $tag) => $this->present($tag, $week[$tag->id] ?? null))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'trending' => $this->trending(),
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'hashtags', true);

        $data = $request->validate([
            'can_trend' => 'sometimes|boolean',
            'can_search' => 'sometimes|boolean',
            'is_nsfw' => 'sometimes|boolean',
            'is_banned' => 'sometimes|boolean',
        ]);

        $tag = Hashtag::query()->findOrFail((int) $id);
        $before = $this->flags($tag);

        foreach (['can_trend', 'can_search', 'is_nsfw', 'is_banned'] as $key) {
            if (array_key_exists($key, $data)) {
                $tag->{$key} = (bool) $data[$key];
            }
        }

        if ($tag->is_banned) {
            $tag->can_trend = false;
            $tag->can_search = false;
        } elseif (array_key_exists('is_banned', $data) && ! array_key_exists('can_search', $data) && ! array_key_exists('can_trend', $data)) {
            $tag->can_trend = true;
            $tag->can_search = true;
        }

        $tag->save();
        TrendingHashtagService::refresh();
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'hashtag.update', 'hashtag', (int) $tag->id, [
            'name' => $tag->name,
            'from' => $before,
            'to' => $this->flags($tag),
        ]);

        return $this->json($this->present($tag, $this->week([$tag->id])[$tag->id] ?? null));
    }

    /**
     * @param  Builder<Hashtag>  $query
     * @return Builder<Hashtag>
     */
    protected function filtered(Builder $query, string $filter): Builder
    {
        $trends = fn ($w) => $w->where('can_trend', true)->orWhereNull('can_trend');
        $searchable = fn ($w) => $w->where('can_search', true)->orWhereNull('can_search');

        return match ($filter) {
            'trending' => $query->where('is_banned', false)->where('is_nsfw', false)->where($trends),
            'kept' => $query->where('is_banned', false)->where(fn ($w) => $w->where('can_trend', false)->orWhere('is_nsfw', true)),
            'sensitive' => $query->where('is_nsfw', true),
            'hidden' => $query->where(fn ($w) => $w->where('is_banned', true)->orWhere(fn ($x) => $x->where('can_search', false)->where('can_trend', false))),
            default => $query,
        };
    }

    protected function flags(Hashtag $tag): array
    {
        return [
            'can_trend' => $tag->can_trend === null ? true : (bool) $tag->can_trend,
            'can_search' => $tag->can_search === null ? true : (bool) $tag->can_search,
            'is_nsfw' => (bool) $tag->is_nsfw,
            'is_banned' => (bool) $tag->is_banned,
        ];
    }

    protected function present(Hashtag $tag, ?array $week): array
    {
        return [
            'id' => (string) $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'url' => $tag->url(),
            'posts' => (int) ($tag->cached_count ?? 0),
            'week' => $week ?? array_fill(0, 7, 0),
            'created_at' => $tag->created_at?->toJSON(),
        ] + $this->flags($tag);
    }

    /**
     * @param  int[]  $ids
     * @return array<int, int[]>
     */
    protected function week(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        sort($ids);

        return Cache::remember(self::WEEK_KEY.md5(implode(',', $ids)), 600, function () use ($ids) {
            $start = now()->subDays(6)->startOfDay();
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $days[$start->copy()->addDays($i)->toDateString()] = $i;
            }

            $out = array_fill_keys($ids, array_fill(0, 7, 0));

            try {
                $rows = DB::table('status_hashtags')
                    ->whereIn('hashtag_id', $ids)
                    ->where('status_id', '>', SnowflakeService::byDate($start))
                    ->where('created_at', '>=', $start)
                    ->selectRaw('hashtag_id, date(created_at) as day, count(*) as total')
                    ->groupBy('hashtag_id', DB::raw('date(created_at)'))
                    ->get();
            } catch (Throwable) {
                return $out;
            }

            foreach ($rows as $row) {
                $day = substr((string) $row->day, 0, 10);
                if (isset($days[$day], $out[$row->hashtag_id])) {
                    $out[$row->hashtag_id][$days[$day]] = (int) $row->total;
                }
            }

            return $out;
        });
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 600, function () {
            return [
                'total' => Hashtag::query()->count(),
                'week' => Hashtag::query()->where('created_at', '>', now()->subDays(7))->count(),
                'kept' => $this->filtered(Hashtag::query(), 'kept')->count(),
                'sensitive' => Hashtag::query()->where('is_nsfw', true)->count(),
                'hidden' => $this->filtered(Hashtag::query(), 'hidden')->count(),
            ];
        });
    }

    protected function trending(): array
    {
        try {
            return collect(TrendingHashtagService::getTrending())
                ->take(5)
                ->map(fn ($tag) => [
                    'id' => (string) $tag['id'],
                    'name' => (string) $tag['hashtag'],
                    'posts' => (int) $tag['total'],
                    'url' => (string) $tag['url'],
                ])
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    protected function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
