<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\RefreshRemoteProfile;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteActorCollections;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteCollection;
use App\Jobs\RemoteCollectionPipeline\ResolveRemoteCollectionItems;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\CollectionItemRemoval;
use App\Models\Profile;
use App\Models\RemoteCollectionActor;
use App\Models\RemoteCollectionItem;
use App\Models\Status;
use App\Models\User;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class RemoteCollectionService
{
    public const int MAX_ITEMS = 200;

    public const int MAX_PER_ACTOR = 100;

    public const int MAX_PINS = 6;

    public const int MAX_PAGES = 10;

    public const int FIRST_LIST = 24;

    public const int STALE_HOURS = 24;

    public const int RETRY_MINUTES = 60;

    public const int RESOLVE_BATCH = 20;

    public const int MAX_ATTEMPTS = 3;

    public const int PREVIEW_ITEMS = 4;

    public const string STATE_IDLE = 'idle';

    public const string STATE_CHECKING = 'checking';

    public const string STATE_UPDATED = 'updated';

    public const string STATE_UNCHANGED = 'unchanged';

    public const string STATE_FAILED = 'failed';

    public const string STATE_FILLING = 'filling';

    public const string TYPE = 'PostCollection';

    private const string SYNC_KEY = 'pf:services:remote-collections:sync:';

    private const string ACTOR_KEY = 'pf:services:remote-collections:actor:';

    private const int SYNC_TTL = 600;

    public static function linkActor(Profile $profile, array $actor): void
    {
        if ($profile->domain === null) {
            return;
        }

        $host = parse_url((string) ($actor['id'] ?? ''), PHP_URL_HOST);
        $collections = self::sameHostUrl($actor['postCollections'] ?? null, $host);
        $pinned = self::sameHostUrl($actor['pinnedCollections'] ?? null, $host);

        if (! $collections && ! $pinned && ! isset($actor['postCollections']) && ! isset($actor['pinnedCollections'])) {
            return;
        }

        $row = RemoteCollectionActor::query()->where('profile_id', $profile->id)->first();

        if (! $collections && ! $pinned && ! $row) {
            return;
        }

        $row ??= new RemoteCollectionActor(['profile_id' => $profile->id]);

        if ($row->collections_url !== $collections) {
            $row->collections_url = $collections;
            $row->collections_synced_at = null;
        }

        if ($row->pinned_url !== $pinned) {
            $row->pinned_url = $pinned;
            $row->pinned_synced_at = null;
        }

        if (! $pinned) {
            $row->pinned_ids = null;
        }

        if ($row->isDirty() || ! $row->exists) {
            $row->save();
        }
    }

    public static function pinsStale(Profile $profile): void
    {
        RemoteCollectionActor::query()->where('profile_id', $profile->id)->update(['pinned_synced_at' => null]);
    }

    public static function resolveLink(string $url, User $viewer): ?Collection
    {
        if (! self::acceptableUrl($url)) {
            return null;
        }

        $existing = Collection::query()->where('uri', $url)->first();

        if ($existing) {
            self::refreshIfStale($existing, $viewer);

            return $existing;
        }

        $collection = self::sync($url, null, true)['collection'];

        if ($collection) {
            self::markViewed($collection);
            self::dispatchResolve($collection);
        }

        return $collection;
    }

    /**
     * @return array{collection: Collection|null, state: string, new_posts: int}
     */
    public static function sync(string $url, ?Collection $existing = null, bool $quick = false): array
    {
        if (! self::acceptableUrl($url)) {
            return self::failed($existing);
        }

        $body = $existing ? ActivityPubFetchService::getConditional($url, $existing->remote_etag) : ActivityPubFetchService::get($url);

        if (! is_string($body)) {
            if ($existing && ActivityPubFetchService::notModified()) {
                self::touch($existing);

                return ['collection' => $existing, 'state' => self::STATE_UNCHANGED, 'new_posts' => 0];
            }

            return self::failed($existing);
        }

        $etag = $existing ? ActivityPubFetchService::lastEtag() : null;
        $parsed = self::parse(json_decode($body, true), $url);

        if (! $parsed) {
            return self::failed($existing);
        }

        $existing ??= Collection::query()->where('uri', $parsed['id'])->first();

        if ($existing && $existing->uri !== $parsed['id']) {
            return self::failed($existing);
        }

        $owner = self::owner($parsed['attributedTo'], $parsed['id']);

        if ($owner === false) {
            if ($existing) {
                self::purge($existing);
            }

            return ['collection' => null, 'state' => self::STATE_FAILED, 'new_posts' => 0];
        }

        if (! $owner || ($existing && (int) $existing->profile_id !== (int) $owner->id)) {
            return self::failed($existing);
        }

        if ($existing && $parsed['updated'] !== null && $parsed['updated'] === $existing->remote_updated && $parsed['totalItems'] === $existing->total_items) {
            self::touch($existing, $etag);

            return ['collection' => $existing, 'state' => self::STATE_UNCHANGED, 'new_posts' => 0];
        }

        $uris = self::itemUris($parsed, $quick);

        if ($uris === null) {
            return self::failed($existing);
        }

        $hash = self::fingerprint($parsed, $uris);

        if ($existing && ! $quick && $existing->remote_hash === $hash) {
            $existing->remote_updated = $parsed['updated'];
            self::touch($existing, $etag);

            return ['collection' => $existing, 'state' => self::STATE_UNCHANGED, 'new_posts' => 0];
        }

        if (! $existing && Collection::query()->where('profile_id', $owner->id)->whereNotNull('uri')->count() >= self::MAX_PER_ACTOR) {
            return ['collection' => null, 'state' => self::STATE_FAILED, 'new_posts' => 0];
        }

        $collection = $existing ?? new Collection;
        $collection->profile_id = $owner->id;
        $collection->uri = $parsed['id'];
        $collection->title = CollectionService::cleanTitle(self::plain($parsed['name']), 100) ?: null;
        $collection->description = CollectionService::cleanDescription(self::plain($parsed['summary']), 1000);
        $collection->is_nsfw = $parsed['sensitive'] ? 1 : 0;
        $collection->visibility = 'public';
        $collection->sort = Collection::SORT_OLDEST;
        $collection->published_at = $collection->published_at ?: (self::date($parsed['published']) ?? now());
        $collection->remote_url = $parsed['url'] ?? $parsed['id'];
        $collection->total_items = $parsed['totalItems'];
        $collection->remote_updated = $quick ? null : $parsed['updated'];
        $collection->remote_hash = $quick ? null : $hash;
        $collection->remote_etag = $quick ? null : $etag;
        $collection->last_fetched_at = now();
        $collection->fetch_failed_at = null;
        $collection->save();

        $added = self::syncItems($collection, $uris, $quick);

        CollectionService::deleteCollection($collection->id);
        self::dispatchResolve($collection);

        if ($quick && $parsed['orderedItems'] === null) {
            RefreshRemoteCollection::dispatch((int) $collection->id);
        }

        return ['collection' => $collection, 'state' => self::STATE_UPDATED, 'new_posts' => $existing ? $added : 0];
    }

    public static function refresh(Collection $collection): void
    {
        $result = self::sync((string) $collection->uri, $collection);

        Cache::put(self::SYNC_KEY.$collection->id, [
            'state' => $result['collection'] ? $result['state'] : self::STATE_FAILED,
            'new_posts' => $result['new_posts'],
        ], self::SYNC_TTL);
    }

    /**
     * @return array{state: string, new_posts: int, resolved: int, total: int, synced_at: string|null}|null
     */
    public static function refreshIfStale(Collection $collection, ?User $viewer): ?array
    {
        if (! $collection->isRemote()) {
            return null;
        }

        if ($viewer) {
            self::markViewed($collection);
            $cached = Cache::get(self::SYNC_KEY.$collection->id);
            $state = is_array($cached) ? ($cached['state'] ?? null) : null;

            if ($state !== self::STATE_CHECKING && self::stale($collection) && ! self::recentlyFailed($collection)) {
                Cache::put(self::SYNC_KEY.$collection->id, ['state' => self::STATE_CHECKING, 'new_posts' => 0], self::SYNC_TTL);
                RefreshRemoteCollection::dispatch((int) $collection->id);
            } else {
                self::dispatchResolve($collection);
            }
        }

        return self::syncState($collection);
    }

    /**
     * @return array{state: string, new_posts: int, resolved: int, total: int, synced_at: string|null}|null
     */
    public static function syncState(Collection $collection): ?array
    {
        if (! $collection->isRemote()) {
            return null;
        }

        $cached = Cache::get(self::SYNC_KEY.$collection->id);
        $state = is_array($cached) ? ($cached['state'] ?? self::STATE_IDLE) : self::STATE_IDLE;
        $resolved = RemoteCollectionItem::query()->where('collection_id', $collection->id)->whereNotNull('status_id')->count();
        $pending = self::pendingQuery($collection)->count();

        if ($state !== self::STATE_CHECKING && $pending > 0) {
            $state = self::STATE_FILLING;
        }

        return [
            'state' => $state,
            'new_posts' => is_array($cached) ? (int) ($cached['new_posts'] ?? 0) : 0,
            'resolved' => $resolved,
            'total' => $resolved + $pending,
            'synced_at' => CollectionService::timestamp($collection->last_fetched_at),
        ];
    }

    public static function resolveBatch(Collection $collection): int
    {
        $rows = self::resolvableQuery($collection)->orderBy('position')->limit(self::RESOLVE_BATCH)->get();

        foreach ($rows as $row) {
            try {
                $status = Helpers::findExistingStatus($row->uri) ?? Helpers::statusFetch($row->uri);
            } catch (\Throwable) {
                $status = null;
            }

            if ($status instanceof Status) {
                $row->status_id = (int) $status->id;
                $row->save();
                self::linkItem($collection, $row);
            } else {
                $row->attempts = $row->attempts + 1;
                $row->save();
            }
        }

        if ($rows->isNotEmpty()) {
            CollectionService::deleteCollection($collection->id);
        }

        return self::resolvableQuery($collection)->count();
    }

    public static function dispatchResolve(Collection $collection): void
    {
        if (self::resolvableQuery($collection)->exists()) {
            ResolveRemoteCollectionItems::dispatch((int) $collection->id);
        }
    }

    public static function refreshActorIfStale(Profile $profile, string $which, ?User $viewer): bool
    {
        if (! $viewer || $profile->domain === null || $profile->status !== null) {
            return false;
        }

        $key = self::ACTOR_KEY.$which.':'.$profile->id;

        if (Cache::has($key)) {
            return true;
        }

        $row = RemoteCollectionActor::query()->where('profile_id', $profile->id)->first();

        if (! $row) {
            if (Helpers::needsFetch($profile) && Cache::add(self::ACTOR_KEY.'profile:'.$profile->id, 1, 3600)) {
                RefreshRemoteProfile::dispatch((int) $profile->id)->onQueue('low');
            }

            return false;
        }

        $url = $which === 'pinned' ? $row->pinned_url : $row->collections_url;
        $synced = $which === 'pinned' ? $row->pinned_synced_at : $row->collections_synced_at;

        if (! $url || ($synced && $synced->gt(now()->subHours(self::STALE_HOURS)))) {
            return false;
        }

        Cache::put($key, 1, 120);
        RefreshRemoteActorCollections::dispatch((int) $profile->id, $which);

        return true;
    }

    public static function syncActor(Profile $profile, string $which): void
    {
        $row = RemoteCollectionActor::query()->where('profile_id', $profile->id)->first();
        $url = $row ? ($which === 'pinned' ? $row->pinned_url : $row->collections_url) : null;

        try {
            if (! $row || ! $url || $profile->domain === null) {
                return;
            }

            $limit = $which === 'pinned' ? self::MAX_PINS : self::MAX_PER_ACTOR;
            $uris = self::listUris($url, $limit);

            if ($uris === null) {
                return;
            }

            $host = parse_url((string) $profile->remote_url, PHP_URL_HOST);
            $uris = array_values(array_filter($uris, fn (string $uri) => self::sameHost($uri, $host)));

            if ($which === 'pinned') {
                $ids = [];

                foreach ($uris as $uri) {
                    $collection = Collection::query()->where('uri', $uri)->first();

                    if (! $collection || self::stale($collection)) {
                        $collection = self::sync($uri, $collection, ! $collection)['collection'];
                    }

                    if ($collection && (int) $collection->profile_id === (int) $profile->id) {
                        $ids[] = (string) $collection->id;
                    }
                }

                $row->pinned_ids = $ids;
                $row->pinned_synced_at = now();
                $row->save();

                return;
            }

            $stored = Collection::query()->where('profile_id', $profile->id)->whereNotNull('uri')->pluck('uri')->all();
            $fresh = array_values(array_diff($uris, $stored));

            foreach (array_slice($fresh, 0, self::FIRST_LIST) as $uri) {
                self::sync($uri, null, true);
            }

            if (count($uris) < self::MAX_PER_ACTOR) {
                Collection::query()
                    ->where('profile_id', $profile->id)
                    ->whereNotNull('uri')
                    ->whereNotIn('uri', $uris === [] ? [''] : $uris)
                    ->get()
                    ->each(fn (Collection $collection) => self::purge($collection));
            }

            $row->collections_synced_at = now();
            $row->save();
        } finally {
            Cache::forget(self::ACTOR_KEY.$which.':'.$profile->id);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function pinnedFor(Profile $profile, ?int $viewerId): array
    {
        $ids = RemoteCollectionActor::query()->where('profile_id', $profile->id)->value('pinned_ids');
        $ids = is_string($ids) ? json_decode($ids, true) : $ids;

        if (! is_array($ids) || $ids === []) {
            return [];
        }

        $ids = array_values(array_map('strval', $ids));

        Collection::query()
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('last_viewed_at')->orWhere('last_viewed_at', '<', now()->subDay()))
            ->update(['last_viewed_at' => now()]);

        return CollectionService::pinnedFor((int) $profile->id, $ids, $viewerId);
    }

    public static function markViewed(Collection $collection): void
    {
        if ($collection->last_viewed_at && $collection->last_viewed_at->gt(now()->subDay())) {
            return;
        }

        Collection::query()->whereKey($collection->id)->update(['last_viewed_at' => now()]);
        $collection->last_viewed_at = now();
    }

    public static function purge(Collection $collection): void
    {
        $id = (int) $collection->id;

        CollectionItem::query()->where('collection_id', $id)->delete();
        RemoteCollectionItem::query()->where('collection_id', $id)->delete();
        CollectionItemRemoval::query()->where('collection_id', $id)->delete();
        $collection->delete();

        CollectionService::deleteCollection($id);
        Cache::forget(self::SYNC_KEY.$id);
    }

    public static function purgeForProfile(int $profileId): void
    {
        Collection::query()
            ->where('profile_id', $profileId)
            ->whereNotNull('uri')
            ->get()
            ->each(fn (Collection $collection) => self::purge($collection));

        RemoteCollectionActor::query()->where('profile_id', $profileId)->delete();
    }

    public static function prune(int $days): int
    {
        $cutoff = now()->subDays(max(1, $days));
        $banned = array_values(array_filter(InstanceService::getBannedDomains() ?? []));
        $count = 0;

        Collection::query()
            ->select('collections.*')
            ->leftJoin('profiles', 'profiles.id', '=', 'collections.profile_id')
            ->whereNotNull('collections.uri')
            ->where(function ($q) use ($cutoff, $banned) {
                $q->where(fn ($w) => $w->whereNotNull('collections.last_viewed_at')->where('collections.last_viewed_at', '<', $cutoff))
                    ->orWhere(fn ($w) => $w->whereNull('collections.last_viewed_at')->where('collections.created_at', '<', $cutoff))
                    ->orWhereNull('profiles.id')
                    ->orWhereNotNull('profiles.status')
                    ->orWhereNotNull('profiles.deleted_at');

                if ($banned !== []) {
                    $q->orWhereIn('profiles.domain', $banned);
                }
            })
            ->chunkById(100, function ($collections) use (&$count) {
                foreach ($collections as $collection) {
                    self::purge($collection);
                    $count++;
                }
            }, 'collections.id', 'id');

        return $count;
    }

    public static function stale(Collection $collection): bool
    {
        return ! $collection->last_fetched_at || $collection->last_fetched_at->lt(now()->subHours(self::STALE_HOURS));
    }

    public static function recentlyFailed(Collection $collection): bool
    {
        return $collection->fetch_failed_at !== null && $collection->fetch_failed_at->gt(now()->subMinutes(self::RETRY_MINUTES));
    }

    public static function acceptableUrl(string $url): bool
    {
        if (strlen($url) > 500 || ! str_starts_with(strtolower($url), 'https://')) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '' || Helpers::isLocalDomain($host)) {
            return false;
        }

        return ! in_array(strtolower($host), array_map('strtolower', InstanceService::getBannedDomains() ?? []), true);
    }

    /**
     * @return array{id: string, attributedTo: string, name: mixed, summary: mixed, url: string|null, image: string|null, sensitive: bool, published: mixed, updated: string|null, totalItems: int|null, orderedItems: array|null, first: mixed}|null
     */
    public static function parse(mixed $doc, string $requested): ?array
    {
        if (! is_array($doc)) {
            return null;
        }

        $types = is_array($doc['type'] ?? null) ? $doc['type'] : [$doc['type'] ?? null];

        if (! in_array(self::TYPE, $types, true)) {
            return null;
        }

        $id = $doc['id'] ?? null;
        $host = parse_url($requested, PHP_URL_HOST);

        if (! is_string($id) || ! self::acceptableUrl($id) || ! self::sameHost($id, $host)) {
            return null;
        }

        $owner = $doc['attributedTo'] ?? null;
        $owner = is_array($owner) ? ($owner['id'] ?? ($owner[0] ?? null)) : $owner;
        $owner = is_array($owner) ? ($owner['id'] ?? null) : $owner;

        if (! is_string($owner) || ! self::sameHost($owner, $host)) {
            return null;
        }

        $url = self::link($doc['url'] ?? null);
        $image = self::link(is_array($doc['image'] ?? null) ? ($doc['image']['url'] ?? null) : ($doc['image'] ?? null));
        $updated = $doc['updated'] ?? null;
        $total = $doc['totalItems'] ?? null;

        return [
            'id' => $id,
            'attributedTo' => $owner,
            'name' => $doc['name'] ?? null,
            'summary' => $doc['summary'] ?? null,
            'url' => is_string($url) && self::acceptableUrl($url) && self::sameHost($url, $host) ? $url : null,
            'image' => is_string($image) ? $image : null,
            'sensitive' => (bool) ($doc['sensitive'] ?? false),
            'published' => $doc['published'] ?? null,
            'updated' => is_string($updated) && strlen($updated) <= 64 ? $updated : null,
            'totalItems' => is_int($total) && $total >= 0 ? $total : null,
            'orderedItems' => is_array($doc['orderedItems'] ?? null) ? $doc['orderedItems'] : null,
            'first' => $doc['first'] ?? null,
        ];
    }

    /**
     * @param  array{id: string, orderedItems: array|null, first: mixed}  $parsed
     * @return list<string>|null
     */
    public static function itemUris(array $parsed, bool $quick = false): ?array
    {
        $uris = [];
        $host = parse_url($parsed['id'], PHP_URL_HOST);

        $add = function (array $items) use (&$uris): bool {
            foreach ($items as $item) {
                $uri = is_array($item) ? ($item['id'] ?? null) : $item;

                if (self::itemUrl($uri)) {
                    $uris[$uri] = true;
                }

                if (count($uris) >= self::MAX_ITEMS) {
                    return false;
                }
            }

            return true;
        };

        if ($parsed['orderedItems'] !== null) {
            $add($parsed['orderedItems']);

            return array_keys($uris);
        }

        $next = $parsed['first'];

        for ($pages = 0; $next && $pages < self::MAX_PAGES; $pages++) {
            if (is_array($next) && isset($next['orderedItems'])) {
                $page = $next;
            } else {
                $link = is_array($next) ? ($next['id'] ?? null) : $next;

                if (! is_string($link) || ! self::sameHost($link, $host)) {
                    break;
                }

                $body = ActivityPubFetchService::fetchRequest($link);
                $page = is_string($body) ? json_decode($body, true) : null;

                if (! is_array($page)) {
                    return $pages === 0 ? null : array_keys($uris);
                }
            }

            $items = $page['orderedItems'] ?? ($page['items'] ?? []);

            if (! is_array($items) || ! $add($items) || $quick) {
                break;
            }

            $next = $page['next'] ?? null;
            $next = is_array($next) ? ($next['id'] ?? null) : $next;
        }

        return array_keys($uris);
    }

    /**
     * @return list<string>|null
     */
    protected static function listUris(string $url, int $limit): ?array
    {
        $body = ActivityPubFetchService::fetchRequest($url);
        $doc = is_string($body) ? json_decode($body, true) : null;
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_array($doc) || ! is_string($doc['id'] ?? null) || ! self::sameHost($doc['id'], $host)) {
            return null;
        }

        $uris = [];
        $page = $doc;
        $next = null;

        for ($pages = 0; $pages < self::MAX_PAGES; $pages++) {
            $items = $page['orderedItems'] ?? ($page['items'] ?? null);

            if (is_array($items)) {
                foreach ($items as $item) {
                    $uri = is_array($item) ? ($item['id'] ?? null) : $item;

                    if (is_string($uri) && self::acceptableUrl($uri)) {
                        $uris[$uri] = true;
                    }

                    if (count($uris) >= $limit) {
                        return array_keys($uris);
                    }
                }
            }

            $next = $pages === 0 && ! is_array($items) ? ($doc['first'] ?? null) : ($page['next'] ?? null);
            $next = is_array($next) ? ($next['id'] ?? null) : $next;

            if (! is_string($next) || ! self::sameHost($next, $host)) {
                break;
            }

            $body = ActivityPubFetchService::fetchRequest($next);
            $page = is_string($body) ? json_decode($body, true) : null;

            if (! is_array($page)) {
                break;
            }
        }

        return array_keys($uris);
    }

    /**
     * @param  list<string>  $uris
     */
    protected static function syncItems(Collection $collection, array $uris, bool $quick): int
    {
        $existing = RemoteCollectionItem::query()->where('collection_id', $collection->id)->get()->keyBy('uri_hash');
        $keep = [];
        $added = 0;

        foreach ($uris as $position => $uri) {
            $hash = hash('sha256', $uri);
            $keep[$hash] = true;
            $row = $existing->get($hash);

            if ($row) {
                if ((int) $row->position !== $position) {
                    $row->position = $position;
                    $row->save();
                }
            } else {
                $status = Helpers::findExistingStatus($uri);
                $row = RemoteCollectionItem::query()->create([
                    'collection_id' => $collection->id,
                    'position' => $position,
                    'uri' => $uri,
                    'uri_hash' => $hash,
                    'status_id' => $status?->id,
                ]);
                $added++;
            }

            if ($row->status_id) {
                self::linkItem($collection, $row);
            }
        }

        if (! $quick) {
            foreach ($existing as $hash => $row) {
                if (isset($keep[$hash])) {
                    continue;
                }

                if ($row->status_id) {
                    CollectionItem::query()->where('collection_id', $collection->id)->where('object_id', $row->status_id)->delete();
                }

                $row->delete();
            }
        }

        return $added;
    }

    protected static function linkItem(Collection $collection, RemoteCollectionItem $row): ?CollectionItem
    {
        if (! $row->status_id || CollectionItemRemoval::query()->where('collection_id', $collection->id)->where('status_id', $row->status_id)->exists()) {
            return null;
        }

        return CollectionItem::query()->updateOrCreate([
            'collection_id' => $collection->id,
            'object_type' => Status::class,
            'object_id' => $row->status_id,
        ], [
            'order' => $row->position,
        ]);
    }

    public static function addItem(Collection $collection, string $uri): ?CollectionItem
    {
        if (! self::itemUrl($uri) && ! Helpers::validateLocalUrl($uri)) {
            return null;
        }

        $hash = hash('sha256', $uri);
        $row = RemoteCollectionItem::query()->where('collection_id', $collection->id)->where('uri_hash', $hash)->first();

        if (! $row) {
            if (RemoteCollectionItem::query()->where('collection_id', $collection->id)->count() >= self::MAX_ITEMS) {
                return null;
            }

            $position = RemoteCollectionItem::query()->where('collection_id', $collection->id)->max('position');
            $status = Helpers::findExistingStatus($uri);
            $row = RemoteCollectionItem::query()->create([
                'collection_id' => $collection->id,
                'position' => $position === null ? 0 : ((int) $position + 1),
                'uri' => $uri,
                'uri_hash' => $hash,
                'status_id' => $status?->id,
            ]);
            $collection->total_items = ($collection->total_items ?? 0) + 1;
            $collection->save();
        }

        CollectionService::deleteCollection($collection->id);

        if (! $row->status_id) {
            self::dispatchResolve($collection);

            return null;
        }

        return self::linkItem($collection, $row);
    }

    public static function removeItem(Collection $collection, string $uri): void
    {
        $row = RemoteCollectionItem::query()->where('collection_id', $collection->id)->where('uri_hash', hash('sha256', $uri))->first();

        if (! $row) {
            return;
        }

        if ($row->status_id) {
            CollectionItem::query()
                ->where('collection_id', $collection->id)
                ->where('object_id', $row->status_id)
                ->get()
                ->each(function (CollectionItem $item) {
                    CollectionNotificationService::forget($item);
                    $item->delete();
                });
        }

        $row->delete();
        $collection->total_items = max(0, ($collection->total_items ?? 1) - 1);
        $collection->save();
        CollectionService::deleteCollection($collection->id);
    }

    protected static function resolvableQuery(Collection $collection)
    {
        $query = self::pendingQuery($collection);

        if (! $collection->last_viewed_at || $collection->last_viewed_at->lt(now()->subDay())) {
            $query->where('position', '<', self::PREVIEW_ITEMS);
        }

        return $query;
    }

    protected static function pendingQuery(Collection $collection)
    {
        return RemoteCollectionItem::query()
            ->where('collection_id', $collection->id)
            ->whereNull('status_id')
            ->where('attempts', '<', self::MAX_ATTEMPTS);
    }

    protected static function owner(string $actor, string $id): Profile|false|null
    {
        if (! self::sameHost($actor, parse_url($id, PHP_URL_HOST))) {
            return false;
        }

        $profile = Helpers::profileFetch($actor);

        if (! $profile) {
            return null;
        }

        if ($profile->domain === null || $profile->status !== null || $profile->is_private) {
            return false;
        }

        return $profile;
    }

    /**
     * @return array{collection: Collection|null, state: string, new_posts: int}
     */
    protected static function failed(?Collection $existing): array
    {
        if ($existing) {
            $existing->fetch_failed_at = now();
            $existing->timestamps = false;
            $existing->save();
            $existing->timestamps = true;
        }

        return ['collection' => $existing, 'state' => self::STATE_FAILED, 'new_posts' => 0];
    }

    protected static function touch(Collection $collection, ?string $etag = null): void
    {
        $collection->last_fetched_at = now();
        $collection->fetch_failed_at = null;

        if ($etag) {
            $collection->remote_etag = $etag;
        }

        $collection->timestamps = false;
        $collection->save();
        $collection->timestamps = true;
    }

    /**
     * @param  array{name: mixed, summary: mixed, image: string|null, sensitive: bool}  $parsed
     * @param  list<string>  $uris
     */
    protected static function fingerprint(array $parsed, array $uris): string
    {
        return hash('sha256', (string) json_encode([$parsed['name'], $parsed['summary'], $parsed['image'], $parsed['sensitive'], $uris]));
    }

    protected static function plain(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = preg_replace('#<br\s*/?>|</p>\s*<p[^>]*>#i', "\n", $value) ?? $value;

        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $date = Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }

        return $date->isFuture() ? null : $date;
    }

    protected static function link(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (! is_array($value)) {
            return null;
        }

        if (is_string($value['href'] ?? null)) {
            return $value['href'];
        }

        return array_is_list($value) && $value !== [] ? self::link($value[0]) : null;
    }

    protected static function itemUrl(mixed $value): bool
    {
        return is_string($value)
            && strlen($value) <= 500
            && str_starts_with(strtolower($value), 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    protected static function sameHost(string $url, mixed $host): bool
    {
        $other = parse_url($url, PHP_URL_HOST);

        return is_string($host) && is_string($other) && strcasecmp($host, $other) === 0;
    }

    protected static function sameHostUrl(mixed $value, mixed $host): ?string
    {
        $value = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($value) && self::acceptableUrl($value) && self::sameHost($value, $host) ? $value : null;
    }
}
