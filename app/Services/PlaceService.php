<?php

namespace App\Services;

use App\Models\Place;
use App\Models\Status;
use Illuminate\Support\Facades\Cache;

class PlaceService
{
    const STATUSES_CACHE_KEY = 'pf:places:v0:sid-cache:by:placeid:';

    const POPULAR_CACHE_KEY = 'pf:search:location:v2:popular';

    const POSTS_COUNT_KEY = 'pf:places:v0:posts-count:';

    const POST_TYPES = ['photo', 'photo:album', 'photo:video:album', 'video', 'video:album'];

    const SEARCH_LIMIT = 30;

    public static function clearStatusesByPlaceId($placeId = false)
    {
        if (! $placeId) {
            return;
        }

        Cache::forget(self::POSTS_COUNT_KEY.$placeId);

        return Cache::forget(self::STATUSES_CACHE_KEY.$placeId);
    }

    public static function getStatusesByPlaceId($placeId = false)
    {
        if (! $placeId) {
            return [];
        }

        return Cache::remember(self::STATUSES_CACHE_KEY.$placeId, now()->addDays(4), function () use ($placeId) {
            return Status::select('id')
                ->wherePlaceId($placeId)
                ->whereScope('public')
                ->whereIn('type', self::POST_TYPES)
                ->orderByDesc('id')
                ->limit(150)
                ->get();
        });
    }

    public static function popular(): array
    {
        return Cache::remember(self::POPULAR_CACHE_KEY, now()->addDays(14), function () {
            return Status::query()
                ->whereNotNull('place_id')
                ->where('id', '>', SnowflakeService::byDate(now()->subDays(290)))
                ->groupBy('place_id')
                ->selectRaw('place_id, count(*) as uses')
                ->orderByDesc('uses')
                ->limit(400)
                ->pluck('uses', 'place_id')
                ->map(fn ($uses) => (int) $uses)
                ->all();
        });
    }

    public static function search(string $query, ?int $viewerId = null): array
    {
        [$key, $places] = self::candidates($query, $viewerId);
        $popular = self::popular();

        return $places
            ->sortBy([
                fn ($a, $b) => (int) ($b->search_name === $key) <=> (int) ($a->search_name === $key),
                fn ($a, $b) => ($popular[$b->id] ?? 0) <=> ($popular[$a->id] ?? 0),
                fn ($a, $b) => (int) $b->population <=> (int) $a->population,
            ])
            ->take(self::SEARCH_LIMIT)
            ->map(fn (Place $place) => self::present($place))
            ->values()
            ->all();
    }

    public static function candidates(string $query, ?int $viewerId = null, int $limit = self::SEARCH_LIMIT * 2): array
    {
        $query = trim($query);

        if (str_contains($query, ',')) {
            [$name, $within] = array_map('trim', explode(',', $query, 2));

            return self::lookup($name, $within, $viewerId, $limit);
        }

        [$key, $places] = self::lookup($query, null, $viewerId, $limit);

        if ($places->isNotEmpty()) {
            return [$key, $places];
        }

        $words = preg_split('/\s+/', $query) ?: [];

        for ($take = 1; $take <= min(2, count($words) - 1); $take++) {
            [$nameKey, $found] = self::lookup(
                implode(' ', array_slice($words, 0, -$take)),
                implode(' ', array_slice($words, -$take)),
                $viewerId,
                $limit,
            );

            if ($found->isNotEmpty()) {
                return [$nameKey, $found];
            }
        }

        return [$key, $places];
    }

    public static function postCounts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return [];
        }

        $cached = Cache::many(array_map(fn (int $id) => self::POSTS_COUNT_KEY.$id, $ids));
        $counts = [];
        $missing = [];

        foreach ($ids as $id) {
            $value = $cached[self::POSTS_COUNT_KEY.$id] ?? null;

            if ($value === null) {
                $missing[] = $id;
            } else {
                $counts[$id] = (int) $value;
            }
        }

        if ($missing !== []) {
            $found = Status::query()
                ->whereIn('place_id', $missing)
                ->where('scope', 'public')
                ->whereIn('type', self::POST_TYPES)
                ->groupBy('place_id')
                ->selectRaw('place_id, count(*) as posts')
                ->pluck('posts', 'place_id');
            $fresh = [];

            foreach ($missing as $id) {
                $counts[$id] = (int) ($found[$id] ?? 0);
                $fresh[self::POSTS_COUNT_KEY.$id] = $counts[$id];
            }

            Cache::putMany($fresh, now()->addHour());
        }

        return $counts;
    }

    public static function present(Place $place): array
    {
        return [
            'id' => $place->id,
            'name' => $place->name,
            'state' => $place->state,
            'country' => $place->country,
            'country_code' => $place->country_code,
            'url' => $place->url(),
            'community' => $place->isCommunity(),
            'pending' => $place->status === Place::PENDING,
        ];
    }

    public static function usableId(mixed $id, ?int $keep = null): ?int
    {
        if (! is_numeric($id) || (int) $id < 1) {
            return null;
        }

        $id = (int) $id;

        if ($keep !== null && $id === $keep) {
            return $id;
        }

        for ($hops = 0; $hops < 4; $hops++) {
            $place = Place::query()->select(['id', 'status', 'merged_into'])->find($id);

            if (! $place) {
                return null;
            }

            if ($place->status === Place::MERGED && $place->merged_into) {
                $id = (int) $place->merged_into;

                continue;
            }

            return in_array($place->status, [Place::APPROVED, Place::PENDING, null], true) ? $id : null;
        }

        return null;
    }

    protected static function lookup(string $name, ?string $within, ?int $viewerId, int $limit): array
    {
        $key = PlaceDataService::searchName($name);
        $plain = str_replace(['%', '_'], '', $name);

        if ($key === '' || $plain === '') {
            return [$key, collect()];
        }

        $like = db_is_pgsql() ? 'ilike' : 'like';
        $within = $within !== null ? str_replace(['%', '_'], '', $within) : null;
        $places = Place::query()
            ->where(function ($q) use ($viewerId) {
                $q->whereIn('status', [Place::APPROVED, Place::MERGED])
                    ->when($viewerId, fn ($own) => $own->orWhere(fn ($pending) => $pending->where('status', Place::PENDING)->where('created_by', $viewerId)));
            })
            ->where(function ($q) use ($key, $plain, $like) {
                $q->where('search_name', 'like', $key.'%')
                    ->orWhere(fn ($legacy) => $legacy->whereNull('search_name')->where('name', $like, $plain.'%'));
            })
            ->when($within !== null && $within !== '', function ($q) use ($within, $like) {
                $q->where(function ($area) use ($within, $like) {
                    $area->where('state', $like, $within.'%')
                        ->orWhere('country', $like, $within.'%')
                        ->orWhere('country_code', strtoupper($within));

                    foreach (PlaceDataService::regionCodes($within) as [$country, $code]) {
                        $area->orWhere(fn ($region) => $region->where('country_code', $country)->where('admin1_code', $code));
                    }
                });
            })
            ->orderByRaw('case when search_name = ? then 0 else 1 end', [$key])
            ->orderByRaw('coalesce(population, 0) desc')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return [$key, self::followMerged($places)];
    }

    protected static function followMerged($places)
    {
        $targets = $places->where('status', Place::MERGED)->pluck('merged_into')->filter()->unique()->values();

        if ($targets->isEmpty()) {
            return $places;
        }

        $found = Place::query()->whereIn('id', $targets)->where('status', Place::APPROVED)->get()->keyBy('id');

        return $places
            ->map(fn (Place $place) => $place->status === Place::MERGED ? $found->get($place->merged_into) : $place)
            ->filter()
            ->unique('id')
            ->values();
    }
}
