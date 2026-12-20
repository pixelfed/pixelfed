<?php

namespace App\Services;

use App\Models\Place;
use App\Models\Status;
use Illuminate\Support\Facades\Cache;

class PlaceService
{
    const STATUSES_CACHE_KEY = 'pf:places:v0:sid-cache:by:placeid:';

    const POPULAR_CACHE_KEY = 'pf:search:location:v2:popular';

    const SEARCH_LIMIT = 30;

    public static function clearStatusesByPlaceId($placeId = false)
    {
        if (! $placeId) {
            return;
        }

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
                ->whereIn('type', ['photo', 'photo:album', 'video'])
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
        $query = trim($query);
        $within = null;

        if (str_contains($query, ',')) {
            [$query, $within] = array_map('trim', explode(',', $query, 2));
        }

        $key = PlaceDataService::searchName($query);
        $name = str_replace(['%', '_'], '', $query);

        if ($key === '' || $name === '') {
            return [];
        }

        $like = db_is_pgsql() ? 'ilike' : 'like';
        $places = Place::query()
            ->where(function ($q) use ($viewerId) {
                $q->whereIn('status', [Place::APPROVED, Place::MERGED])
                    ->when($viewerId, fn ($own) => $own->orWhere(fn ($pending) => $pending->where('status', Place::PENDING)->where('created_by', $viewerId)));
            })
            ->where(function ($q) use ($key, $name, $like) {
                $q->where('search_name', 'like', $key.'%')
                    ->orWhere(fn ($legacy) => $legacy->whereNull('search_name')->where('name', $like, $name.'%'));
            })
            ->when($within !== null && $within !== '', function ($q) use ($within, $like) {
                $within = str_replace(['%', '_'], '', $within);

                $q->where(function ($area) use ($within, $like) {
                    $area->where('state', $like, $within.'%')
                        ->orWhere('country', $like, $within.'%')
                        ->orWhere('country_code', strtoupper($within));
                });
            })
            ->orderByRaw('case when search_name = ? then 0 else 1 end', [$key])
            ->orderByRaw('coalesce(population, 0) desc')
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT * 2)
            ->get();

        $popular = self::popular();
        $places = self::followMerged($places);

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
