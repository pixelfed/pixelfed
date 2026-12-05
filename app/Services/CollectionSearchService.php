<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Util\ActivityPub\Helpers;

class CollectionSearchService
{
    public const int PREVIEWS = 4;

    /**
     * @return list<array<string, mixed>>
     */
    public static function search(string $query, int $viewerId, int $limit = 20, int $offset = 0): array
    {
        $term = trim($query);

        if ($term === '' || ! self::searchable($term)) {
            return [];
        }

        $operator = db_is_pgsql() ? 'ilike' : 'like';
        $contains = '%'.self::escape($term).'%';
        $prefix = self::escape($term).'%';
        $hidden = self::hiddenOwners($viewerId);

        $candidates = Collection::query()
            ->select('collections.*')
            ->join('profiles', 'profiles.id', '=', 'collections.profile_id')
            ->where('collections.visibility', 'public')
            ->whereNotNull('collections.published_at')
            ->whereNull('profiles.domain')
            ->whereNull('profiles.status')
            ->whereNull('profiles.deleted_at')
            ->where('profiles.is_private', false)
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('collections.profile_id', $hidden))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('collection_items')->whereColumn('collection_items.collection_id', 'collections.id'))
            ->where(function ($q) use ($operator, $contains) {
                $q->whereRaw("collections.title {$operator} ? escape '!'", [$contains])
                    ->orWhereRaw("collections.description {$operator} ? escape '!'", [$contains]);
            })
            ->orderByRaw(
                "case when collections.title {$operator} ? escape '!' then 0 when collections.title {$operator} ? escape '!' then 1 else 2 end",
                [$prefix, $contains]
            )
            ->orderByDesc('collections.updated_at')
            ->orderByDesc('collections.id')
            ->offset($offset)
            ->limit($limit + 10)
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        $counts = CollectionItem::query()->whereIn('collection_id', $candidates->pluck('id')->all())
            ->groupBy('collection_id')
            ->selectRaw('collection_id, count(*) as aggregate')
            ->pluck('aggregate', 'collection_id');

        $res = [];

        foreach ($candidates as $collection) {
            $item = self::present($collection, $viewerId, (int) ($counts[$collection->id] ?? 0));

            if ($item) {
                $res[] = $item;
            }

            if (count($res) >= $limit) {
                break;
            }
        }

        return $res;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function resolveRemoteLink(string $url, User $viewer): ?array
    {
        $collection = RemoteCollectionService::resolveLink($url, $viewer);

        if (! $collection || ! CollectionService::canView($collection, $viewer)) {
            return null;
        }

        $item = self::present($collection, (int) $viewer->profile_id, null, false);

        if ($item) {
            $item['sync'] = RemoteCollectionService::syncState($collection);
        }

        return $item;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function resolveLink(string $url, User $viewer): ?array
    {
        $local = Helpers::validateLocalUrl($url);

        if (! is_string($local)) {
            return null;
        }

        $path = parse_url($local, PHP_URL_PATH);

        if (! is_string($path) || ! preg_match('#^/c/(\d+)/?$#', $path, $match)) {
            return null;
        }

        $collection = Collection::query()->find($match[1]);

        if (! $collection || ! CollectionService::canView($collection, $viewer)) {
            return null;
        }

        return self::present($collection, (int) $viewer->profile_id, null, false);
    }

    public static function searchable(string $term): bool
    {
        return ! str_starts_with($term, '@') && ! str_contains($term, '@') && ! preg_match('#^https?://#i', $term);
    }

    public static function escape(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected static function present(Collection $collection, int $viewerId, ?int $count, bool $requireCover = true): ?array
    {
        $item = CollectionService::toApi($collection, $viewerId, $count);

        if (! $item || ($requireCover && (! $item['thumbnail'] || $item['post_count'] < 1))) {
            return null;
        }

        $item['previews'] = CollectionService::covers($collection, self::PREVIEWS);

        return $item;
    }

    /**
     * @return list<int>
     */
    protected static function hiddenOwners(int $viewerId): array
    {
        $ids = array_map('intval', UserFilterService::filters($viewerId));

        foreach (UserFilterService::searchExcludedProfileIds($viewerId) as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id !== $viewerId)));
    }
}
