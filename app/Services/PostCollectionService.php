<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class PostCollectionService
{
    public const int PAGE_SIZE = 20;

    public const string CONTEXT_NAMESPACE = 'http://pixelfed.org/ns#';

    public const array ACTOR_CONTEXT_TERMS = [
        'postCollections' => [
            '@id' => 'pixelfed:postCollections',
            '@type' => '@id',
        ],
        'pinnedCollections' => [
            '@id' => 'pixelfed:pinnedCollections',
            '@type' => '@id',
        ],
    ];

    private const string ITEMS_CACHE_KEY = 'pf:services:post-collections:items:';

    private const int ITEMS_CACHE_TTL = 600;

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled');
    }

    public static function id(Collection|int|string $collection): string
    {
        return url('/c/'.($collection instanceof Collection ? $collection->id : $collection));
    }

    public static function owner(Collection $collection): ?Profile
    {
        $owner = $collection->profile;

        return $owner && self::profileFederates($owner) ? $owner : null;
    }

    public static function profileFederates(Profile $profile): bool
    {
        return $profile->domain === null
            && $profile->status === null
            && $profile->deleted_at === null
            && ! $profile->is_private;
    }

    public static function federates(Collection $collection): bool
    {
        return self::enabled()
            && $collection->visibility === 'public'
            && $collection->published_at !== null
            && self::owner($collection) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function actorProperties(Profile $profile): array
    {
        return [
            'postCollections' => $profile->permalink('/collections'),
            'pinnedCollections' => $profile->permalink('/collections/pinned'),
        ];
    }

    /**
     * @return list<string|array<string, string>>
     */
    public static function context(): array
    {
        return [
            'https://www.w3.org/ns/activitystreams',
            [
                'pixelfed' => self::CONTEXT_NAMESPACE,
                'PostCollection' => 'pixelfed:PostCollection',
                'sensitive' => 'as:sensitive',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function document(Collection $collection, ?int $page = null): ?array
    {
        $owner = self::owner($collection);

        if (! $owner) {
            return null;
        }

        $id = self::id($collection);
        $cover = self::cover($collection);

        $head = [
            '@context' => self::context(),
            'id' => $id,
            'type' => 'PostCollection',
            'attributedTo' => $owner->permalink(),
            'name' => $collection->title ?: 'Collection',
        ];

        if ($collection->description) {
            $head['summary'] = '<p>'.str_replace(["\r\n", "\r", "\n"], '<br>', e($collection->description)).'</p>';
        }

        $head['url'] = $id;

        if ($cover) {
            $head['image'] = $cover['image'];
        }

        $head['sensitive'] = (bool) $collection->is_nsfw || ($cover['sensitive'] ?? false);
        $head['published'] = self::date($collection->published_at);
        $head['updated'] = self::date($collection->updated_at ?? $collection->published_at);

        return self::paged($id, self::itemUris($collection), $page, $head);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function collectionsDocument(Profile $profile, ?int $page = null): ?array
    {
        return self::paged($profile->permalink('/collections'), self::collectionUris($profile), $page);
    }

    /**
     * @return array<string, mixed>
     */
    public static function pinnedDocument(Profile $profile): array
    {
        $items = self::pinnedUris($profile);

        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $profile->permalink('/collections/pinned'),
            'type' => 'OrderedCollection',
            'totalItems' => count($items),
            'orderedItems' => $items,
        ];
    }

    /**
     * @return list<string>
     */
    public static function itemUris(Collection $collection): array
    {
        $updated = $collection->updated_at?->getTimestamp() ?? 0;

        return Cache::remember(
            self::ITEMS_CACHE_KEY.$collection->id.':'.$updated,
            self::ITEMS_CACHE_TTL,
            function () use ($collection) {
                $direction = CollectionService::normalizeSort($collection->sort) === Collection::SORT_RECENT ? 'desc' : 'asc';

                $statuses = CollectionItem::whereCollectionId($collection->id)
                    ->orderBy('order', $direction)
                    ->orderBy('id', $direction)
                    ->limit(CollectionService::MAX_ITEMS_CEILING)
                    ->pluck('object_id')
                    ->map(fn ($id) => StatusService::get($id, false));

                $uris = [];

                foreach (CollectionService::filterVisible($statuses, (int) $collection->profile_id) as $status) {
                    $uri = $status['uri'] ?? null;

                    if (is_string($uri) && filter_var($uri, FILTER_VALIDATE_URL)) {
                        $uris[$uri] = true;
                    }
                }

                return array_keys($uris);
            }
        );
    }

    /**
     * @return list<string>
     */
    public static function collectionUris(Profile $profile): array
    {
        if (! self::profileFederates($profile)) {
            return [];
        }

        return Collection::query()
            ->where('profile_id', $profile->id)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id) => self::id($id))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function pinnedUris(Profile $profile): array
    {
        if (! self::profileFederates($profile)) {
            return [];
        }

        $ids = ProfileDisplayService::forProfile($profile->id)['pinned_collections'];

        if ($ids === []) {
            return [];
        }

        $public = Collection::query()
            ->where('profile_id', $profile->id)
            ->whereIn('id', $ids)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return array_values(array_map(
            fn (string $id) => self::id($id),
            array_filter($ids, fn (string $id) => in_array($id, $public, true))
        ));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function response(array $document, ?Request $request = null): Response
    {
        $body = (string) json_encode($document, JSON_UNESCAPED_SLASHES);
        $etag = '"'.hash('xxh128', $body).'"';

        if ($request && self::etagMatches($request->header('If-None-Match'), $etag)) {
            return response('', 304, ['ETag' => $etag, 'Vary' => 'Accept']);
        }

        return response($body, 200, [
            'Content-Type' => 'application/activity+json',
            'Vary' => 'Accept',
            'ETag' => $etag,
        ]);
    }

    public static function etagMatches(mixed $header, string $etag): bool
    {
        if (! is_string($header) || $header === '') {
            return false;
        }

        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*' || preg_replace('#^W/#', '', $candidate) === $etag) {
                return true;
            }
        }

        return false;
    }

    public static function pageNumber(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $page = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($page) ? $page : 0;
    }

    /**
     * @param  list<string>  $items
     * @param  array<string, mixed>  $head
     * @return array<string, mixed>|null
     */
    protected static function paged(string $id, array $items, ?int $page, array $head = []): ?array
    {
        $total = count($items);
        $last = max(1, (int) ceil($total / self::PAGE_SIZE));

        if ($page !== null) {
            if ($page < 1 || $page > $last) {
                return null;
            }

            $res = [
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $id.'?page='.$page,
                'type' => 'OrderedCollectionPage',
                'partOf' => $id,
            ];

            if ($page > 1) {
                $res['prev'] = $id.'?page='.($page - 1);
            }

            if ($page < $last) {
                $res['next'] = $id.'?page='.($page + 1);
            }

            $res['orderedItems'] = array_slice($items, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

            return $res;
        }

        $res = $head ?: [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $id,
            'type' => 'OrderedCollection',
        ];

        $res['totalItems'] = $total;

        if ($total <= self::PAGE_SIZE) {
            $res['orderedItems'] = $items;
        } else {
            $res['first'] = $id.'?page=1';
            $res['last'] = $id.'?page='.$last;
        }

        return $res;
    }

    /**
     * @return array{image: array<string, string>, sensitive: bool}|null
     */
    protected static function cover(Collection $collection): ?array
    {
        $thumbnail = CollectionService::thumbnail($collection);

        if (! $thumbnail) {
            return null;
        }

        $status = StatusService::get($thumbnail['status_id'], false);
        $media = is_array($status) ? ($status['media_attachments'][0] ?? null) : null;
        $isImage = ($thumbnail['type'] ?? null) === 'image';
        $url = $isImage ? $thumbnail['url'] : $thumbnail['preview_url'];

        if (! is_string($url) || $url === '') {
            return null;
        }

        $image = ['type' => 'Image', 'url' => $url];

        if ($isImage && is_array($media) && is_string($media['mime'] ?? null) && $media['mime'] !== '') {
            $image['mediaType'] = $media['mime'];
        }

        return ['image' => $image, 'sensitive' => $thumbnail['sensitive']];
    }

    protected static function date(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        $date = $value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        return $date->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
