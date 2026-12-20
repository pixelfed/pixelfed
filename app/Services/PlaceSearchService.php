<?php

namespace App\Services;

use App\Models\Place;

class PlaceSearchService
{
    public const MIXED_LIMIT = 5;

    public const PREVIEWS = 3;

    public const PREVIEW_SCAN = 24;

    public static function searchable(string $query): bool
    {
        $query = trim($query);

        return mb_strlen($query) >= 2
            && ! preg_match('#^https?://#i', $query)
            && ! str_starts_with($query, '@')
            && ! str_starts_with($query, '#');
    }

    public static function results(string $query, int $viewerId, bool $everything, int $limit, int $offset = 0): array
    {
        if (! self::searchable($query) || $limit < 1) {
            return [];
        }

        [$key, $places] = PlaceService::candidates($query, $viewerId);

        if ($places->isEmpty()) {
            return [];
        }

        $counts = PlaceService::postCounts($places->pluck('id')->all());

        $ranked = $places
            ->filter(fn (Place $place) => $everything || ($counts[$place->id] ?? 0) > 0)
            ->sortBy([
                fn ($a, $b) => (int) ($b->search_name === $key) <=> (int) ($a->search_name === $key),
                fn ($a, $b) => ($counts[$b->id] ?? 0) <=> ($counts[$a->id] ?? 0),
                fn ($a, $b) => (int) $b->population <=> (int) $a->population,
                fn ($a, $b) => (int) $a->id <=> (int) $b->id,
            ])
            ->slice($offset, $limit)
            ->values();

        $hidden = $everything ? self::hiddenAccounts($viewerId) : [];

        return $ranked
            ->map(fn (Place $place) => self::present(
                $place,
                $counts[$place->id] ?? 0,
                $everything ? self::previews((int) $place->id, $hidden) : [],
            ))
            ->all();
    }

    public static function previews(int $placeId, array $hidden = []): array
    {
        $previews = [];
        $ids = collect(PlaceService::getStatusesByPlaceId($placeId))->take(self::PREVIEW_SCAN);

        foreach ($ids as $row) {
            $status = StatusService::get((int) (is_object($row) ? $row->id : $row), false);

            if (! is_array($status) || ! empty($status['sensitive']) || empty($status['media_attachments'])) {
                continue;
            }

            if (isset($hidden[(int) ($status['account']['id'] ?? 0)])) {
                continue;
            }

            $media = $status['media_attachments'][0];
            $url = $media['preview_url'] ?? $media['url'] ?? null;

            if (! $url) {
                continue;
            }

            $previews[] = [
                'id' => (string) $status['id'],
                'url' => $url,
                'blurhash' => $media['blurhash'] ?? null,
                'description' => $media['description'] ?? null,
            ];

            if (count($previews) >= self::PREVIEWS) {
                break;
            }
        }

        return $previews;
    }

    public static function present(Place $place, int $posts, array $previews = []): array
    {
        return [
            'id' => (string) $place->id,
            'slug' => $place->slug,
            'name' => $place->name,
            'state' => $place->state,
            'country' => $place->country,
            'country_code' => $place->country_code,
            'url' => $place->url(),
            'community' => $place->isCommunity(),
            'pending' => $place->status === Place::PENDING,
            'approximate' => (bool) $place->approximate,
            'posts_count' => $posts,
            'previews' => $previews,
        ];
    }

    protected static function hiddenAccounts(int $viewerId): array
    {
        return array_flip(array_map('intval', array_merge(
            (array) UserFilterService::blocks($viewerId),
            (array) UserFilterService::mutes($viewerId),
        )));
    }
}
