<?php

namespace App\Services;

use App\Models\Place;
use App\Models\PlaceRegion;
use App\Models\PlaceSuggestion;
use App\Models\Status;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommunityPlaceService
{
    public const NAME_MIN = 2;

    public const NAME_MAX = 60;

    public const NOTE_MAX = 200;

    public const PENDING_LIMIT = 10;

    public const COUNTRIES_KEY = 'pf:places:countries:v1';

    public const REGIONS_KEY = 'pf:places:regions:v1:';

    public const ID_LOCK = 'pf:places:community-id';

    public static function countries(): array
    {
        return Cache::remember(self::COUNTRIES_KEY, now()->addDay(), function () {
            return PlaceRegion::query()->distinct()->pluck('country_code')
                ->merge(Place::query()->whereNotNull('country_code')->distinct()->pluck('country_code'))
                ->map(fn ($code) => strtoupper((string) $code))
                ->filter(fn ($code) => preg_match('/^[A-Z]{2}$/', $code) === 1)
                ->unique()
                ->map(fn ($code) => ['code' => $code, 'name' => PlaceDataService::countryName($code)])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        });
    }

    public static function hasCountry(string $code): bool
    {
        return collect(self::countries())->contains('code', strtoupper($code));
    }

    public static function regions(string $country): array
    {
        $country = strtoupper($country);

        return Cache::remember(self::REGIONS_KEY.$country, now()->addDay(), function () use ($country) {
            return PlaceRegion::query()
                ->where('country_code', $country)
                ->orderBy('name')
                ->get(['code', 'name'])
                ->map(fn (PlaceRegion $region) => ['code' => $region->code, 'name' => $region->name])
                ->all();
        });
    }

    public static function regionName(string $country, ?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return collect(self::regions($country))->firstWhere('code', $code)['name'] ?? null;
    }

    public static function cleanName(?string $name): string
    {
        $name = strip_tags((string) $name);
        $name = preg_replace('/[\p{C}]+/u', '', $name) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }

    public static function nameError(string $name): ?string
    {
        $length = mb_strlen($name);

        if ($length < self::NAME_MIN || $length > self::NAME_MAX) {
            return 'Place names are '.self::NAME_MIN.' to '.self::NAME_MAX.' characters.';
        }

        if (preg_match('~(https?://|www\.|\.[a-z]{2,}/)~i', $name) === 1) {
            return 'Place names cannot be links.';
        }

        if (preg_match('/\p{L}/u', $name) !== 1) {
            return 'Place names need at least one letter.';
        }

        return null;
    }

    public static function areaError(string $country, ?string $region): ?string
    {
        if (! self::hasCountry($country)) {
            return 'Pick a country.';
        }

        $regions = self::regions($country);

        if ($regions === []) {
            return null;
        }

        return collect($regions)->contains('code', (string) $region) ? null : 'Pick a state or province.';
    }

    public static function match(string $name, string $country, ?string $region, ?int $exceptId = null): ?Place
    {
        $key = PlaceDataService::matchKey($name);
        $prefix = mb_substr(PlaceDataService::searchName($name), 0, 3);

        if ($key === '' || $prefix === '') {
            return null;
        }

        $order = [Place::APPROVED => 0, Place::PENDING => 1, Place::MERGED => 2, Place::HIDDEN => 3];

        return Place::query()
            ->where('country_code', strtoupper($country))
            ->when($region !== null && $region !== '', fn ($q) => $q->where('admin1_code', $region))
            ->where('search_name', 'like', $prefix.'%')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->limit(500)
            ->get()
            ->filter(fn (Place $place) => PlaceDataService::matchKey($place->name) === $key)
            ->sortBy(fn (Place $place) => $order[$place->status] ?? 9)
            ->first();
    }

    public static function lookalikes(Place $place, int $limit = 5): Collection
    {
        $key = PlaceDataService::matchKey($place->name);
        $prefix = mb_substr(PlaceDataService::searchName($place->name), 0, 3);

        if ($key === '' || $prefix === '' || ! $place->country_code) {
            return collect();
        }

        return Place::query()
            ->where('country_code', $place->country_code)
            ->when($place->admin1_code, fn ($q) => $q->where('admin1_code', $place->admin1_code))
            ->where('search_name', 'like', $prefix.'%')
            ->where('id', '!=', $place->id)
            ->where('status', Place::APPROVED)
            ->limit(500)
            ->get()
            ->map(function (Place $candidate) use ($key) {
                $other = PlaceDataService::matchKey($candidate->name);
                $candidate->setAttribute('distance', $other === $key ? 0 : levenshtein(substr($key, 0, 255), substr($other, 0, 255)));

                return $candidate;
            })
            ->filter(fn (Place $candidate) => $candidate->getAttribute('distance') <= 3)
            ->sortBy([['distance', 'asc'], ['source', 'desc'], ['population', 'desc']])
            ->take($limit)
            ->values();
    }

    public static function center(string $country, ?string $region): ?array
    {
        $query = PlaceRegion::query()->where('country_code', strtoupper($country))->whereNotNull('lat')->whereNotNull('lng');

        if ($region) {
            $match = (clone $query)->where('code', $region)->first();

            if ($match) {
                return [(float) $match->lat, (float) $match->lng];
            }
        }

        $row = $query->selectRaw('avg(lat) as center_lat, avg(lng) as center_lng')->first();

        $lat = $row?->getAttribute('center_lat');
        $lng = $row?->getAttribute('center_lng');

        return $lat !== null ? [round((float) $lat, 6), round((float) $lng, 6)] : null;
    }

    public static function insideCountry(float $lat, float $lng, string $country): bool
    {
        $latSpan = 1.0;
        $lngSpan = min(10.0, 1.0 / max(cos(deg2rad($lat)), 0.1));

        $nearby = Place::query()
            ->where('source', Place::OFFICIAL)
            ->whereBetween('lat', [$lat - $latSpan, $lat + $latSpan])
            ->whereBetween('long', [$lng - $lngSpan, $lng + $lngSpan])
            ->whereNotNull('country_code')
            ->limit(200)
            ->pluck('country_code')
            ->unique();

        return $nearby->isEmpty() || $nearby->contains(strtoupper($country));
    }

    public static function create(int $profileId, string $name, string $country, ?string $region, ?float $lat = null, ?float $lng = null): Place
    {
        $country = strtoupper($country);
        $region = $region !== null && $region !== '' ? $region : null;

        if ($lat !== null && $lng !== null) {
            $lat = round($lat, 2);
            $lng = round($lng, 2);
            $approximate = false;
        } else {
            [$lat, $lng] = self::center($country, $region) ?? [null, null];
            $approximate = true;
        }

        return Cache::lock(self::ID_LOCK, 10)->block(5, function () use ($profileId, $name, $country, $region, $lat, $lng, $approximate) {
            $id = max(Place::COMMUNITY_START_ID, (int) Place::query()->max('id') + 1);
            $now = now();

            DB::table('places')->insert([
                'id' => $id,
                'name' => $name,
                'slug' => Str::slug($name) ?: 'place',
                'search_name' => PlaceDataService::searchName($name),
                'state' => self::regionName($country, $region),
                'country' => PlaceDataService::countryName($country),
                'country_code' => $country,
                'admin1_code' => $region,
                'lat' => $lat,
                'long' => $lng,
                'approximate' => $approximate,
                'source' => Place::COMMUNITY,
                'status' => Place::PENDING,
                'created_by' => $profileId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Cache::forget(self::COUNTRIES_KEY);

            return Place::query()->findOrFail($id);
        });
    }

    public static function pendingCount(int $profileId): int
    {
        return Place::query()->where('created_by', $profileId)->where('status', Place::PENDING)->count();
    }

    public static function suggest(Place $place, int $profileId, array $data): PlaceSuggestion
    {
        return PlaceSuggestion::query()->updateOrCreate(
            ['place_id' => $place->id, 'profile_id' => $profileId, 'status' => PlaceSuggestion::OPEN],
            [
                'name' => $data['name'] ?? null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'admin1_code' => $data['admin1_code'] ?? null,
                'note' => $data['note'] ?? null,
            ],
        );
    }

    public static function update(Place $place, array $changes): Place
    {
        if (array_key_exists('name', $changes)) {
            $place->name = $changes['name'];
            $place->slug = Str::slug($changes['name']) ?: 'place';
            $place->search_name = PlaceDataService::searchName($changes['name']);
        }

        if (array_key_exists('country_code', $changes)) {
            $country = strtoupper((string) $changes['country_code']);
            $region = $changes['admin1_code'] ?? null;
            $place->country_code = $country;
            $place->country = PlaceDataService::countryName($country);
            $place->admin1_code = $region;
            $place->state = self::regionName($country, $region);
        }

        if (array_key_exists('lat', $changes) && array_key_exists('lng', $changes)) {
            if ($changes['lat'] !== null && $changes['lng'] !== null) {
                $place->lat = round((float) $changes['lat'], 6);
                $place->long = round((float) $changes['lng'], 6);
                $place->approximate = false;
            } else {
                [$lat, $lng] = self::center((string) $place->country_code, $place->admin1_code) ?? [null, null];
                $place->lat = $lat;
                $place->long = $lng;
                $place->approximate = true;
            }
        } elseif (array_key_exists('country_code', $changes) && $place->approximate) {
            [$lat, $lng] = self::center((string) $place->country_code, $place->admin1_code) ?? [null, null];
            $place->lat = $lat;
            $place->long = $lng;
        }

        $place->save();
        self::forgetPosts((int) $place->id);

        return $place;
    }

    public static function approve(Place $place, int $actorId): Place
    {
        $place->status = Place::APPROVED;
        $place->reviewed_by = $actorId;
        $place->reviewed_at = now();
        $place->save();

        return $place;
    }

    public static function hide(Place $place, int $actorId): int
    {
        $ids = Status::query()->where('place_id', $place->id)->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            Status::query()->whereIn('id', $chunk->all())->update(['place_id' => null]);
            $chunk->each(fn ($id) => StatusService::del($id));
        }

        $place->status = Place::HIDDEN;
        $place->reviewed_by = $actorId;
        $place->reviewed_at = now();
        $place->save();
        PlaceService::clearStatusesByPlaceId($place->id);

        return $ids->count();
    }

    public static function merge(Place $from, Place $into, int $actorId): int
    {
        $ids = Status::query()->where('place_id', $from->id)->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            Status::query()->whereIn('id', $chunk->all())->update(['place_id' => $into->id]);
            $chunk->each(fn ($id) => StatusService::del($id));
        }

        $aliases = collect($into->aliases ?? [])->push($from->name)
            ->filter(fn ($alias) => PlaceDataService::matchKey((string) $alias) !== PlaceDataService::matchKey($into->name))
            ->unique(fn ($alias) => PlaceDataService::matchKey((string) $alias))
            ->values()
            ->all();
        $into->aliases = $aliases ?: null;
        $into->save();

        Place::query()->where('merged_into', $from->id)->update(['merged_into' => $into->id]);

        $from->status = Place::MERGED;
        $from->merged_into = $into->id;
        $from->reviewed_by = $actorId;
        $from->reviewed_at = now();
        $from->save();

        PlaceService::clearStatusesByPlaceId($from->id);
        PlaceService::clearStatusesByPlaceId($into->id);

        return $ids->count();
    }

    public static function forgetPosts(int $placeId): void
    {
        Status::query()->where('place_id', $placeId)->select('id')->chunkById(500, function ($statuses) {
            $statuses->each(fn ($status) => StatusService::del($status->id));
        });

        PlaceService::clearStatusesByPlaceId($placeId);
    }
}
