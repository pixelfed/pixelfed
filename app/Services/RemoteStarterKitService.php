<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\RefreshRemoteProfile;
use App\Jobs\RemoteStarterKitPipeline\RefreshRemoteActorKits;
use App\Jobs\RemoteStarterKitPipeline\RefreshRemoteStarterKit;
use App\Jobs\RemoteStarterKitPipeline\ResolveRemoteStarterKitItems;
use App\Models\FeatureAuthorization;
use App\Models\Profile;
use App\Models\RemoteCollectionActor;
use App\Models\RemoteStarterKitItem;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\StarterKitReport;
use App\Models\User;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RemoteStarterKitService
{
    public const string TYPE = 'FeaturedCollection';

    public const string ITEM_TYPE = 'FeaturedItem';

    public const int MAX_PER_ACTOR = 20;

    public const int MAX_PAGES = 5;

    public const int STALE_HOURS = 24;

    public const int RETRY_MINUTES = 60;

    public const int RESOLVE_BATCH = 10;

    public const int MAX_ATTEMPTS = 3;

    public const int PRUNE_DAYS = 30;

    public const string STATE_IDLE = 'idle';

    public const string STATE_CHECKING = 'checking';

    public const string STATE_UPDATED = 'updated';

    public const string STATE_UNCHANGED = 'unchanged';

    public const string STATE_FAILED = 'failed';

    public const string STATE_FILLING = 'filling';

    private const string SYNC_KEY = 'pf:services:remote-starter-kits:sync:';

    private const string ACTOR_KEY = 'pf:services:remote-starter-kits:actor:';

    private const string OPENED_KEY = 'pf:services:remote-starter-kits:opened:';

    private const int SYNC_TTL = 600;

    private const string SWITCH_KEY = 'pixelfed.starter_kits.remote';

    private const string BLOCKED_KEY = 'pixelfed.starter_kits.blocked_domains';

    public static function enabled(): bool
    {
        if (! StarterKitService::enabled() || ! StarterKitFederationService::enabled()) {
            return false;
        }

        return self::switchedOn();
    }

    public static function switchedOn(): bool
    {
        $value = config_cache(self::SWITCH_KEY);

        return $value === null || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setSwitch(bool $on): void
    {
        ConfigCacheService::put(self::SWITCH_KEY, $on);
    }

    /**
     * @return list<string>
     */
    public static function blockedDomains(): array
    {
        $raw = (string) config_cache(self::BLOCKED_KEY);

        return array_values(array_unique(array_filter(array_map(fn (string $d) => strtolower(trim($d)), explode(',', $raw)))));
    }

    public static function blockDomain(string $domain): void
    {
        $domain = strtolower(trim($domain));

        if ($domain === '' || in_array($domain, self::blockedDomains(), true)) {
            return;
        }

        ConfigCacheService::put(self::BLOCKED_KEY, implode(',', [...self::blockedDomains(), $domain]));
    }

    public static function unblockDomain(string $domain): void
    {
        $domain = strtolower(trim($domain));
        $left = array_values(array_filter(self::blockedDomains(), fn (string $d) => $d !== $domain));

        ConfigCacheService::put(self::BLOCKED_KEY, implode(',', $left));
    }

    public static function domainAllowed(?string $host): bool
    {
        if (! is_string($host) || $host === '' || Helpers::isLocalDomain($host)) {
            return false;
        }

        $host = strtolower($host);

        if (in_array($host, array_map('strtolower', InstanceService::getBannedDomains() ?? []), true)) {
            return false;
        }

        return ! in_array($host, self::blockedDomains(), true);
    }

    public static function acceptableUrl(mixed $url): bool
    {
        if (! is_string($url) || strlen($url) > 500 || ! str_starts_with(strtolower($url), 'https://')) {
            return false;
        }

        return self::domainAllowed(parse_url($url, PHP_URL_HOST));
    }

    public static function owner(StarterKit $kit): ?Profile
    {
        $owner = $kit->profile;

        return $owner && $owner->domain !== null && $owner->status === null && ! $owner->deleted_at ? $owner : null;
    }

    public static function available(StarterKit $kit): bool
    {
        return $kit->isRemote() && self::enabled() && self::domainAllowed($kit->domain) && self::owner($kit) !== null;
    }

    public static function canView(StarterKit $kit, ?int $viewerId): bool
    {
        if (! self::available($kit)) {
            return false;
        }

        if ($kit->hidden_at) {
            return StarterKitService::staffViewer($viewerId);
        }

        if (! $viewerId) {
            return true;
        }

        return ! CollectionService::blocks($viewerId, (int) $kit->profile_id)
            && ! CollectionService::blocks((int) $kit->profile_id, $viewerId)
            && ! CollectionService::blocksDomain($viewerId, $kit->domain);
    }

    public static function find(string $url): ?StarterKit
    {
        return StarterKit::query()->with('profile')->whereNotNull('uri')
            ->where(fn ($q) => $q->where('uri', $url)->orWhere('remote_url', $url))
            ->first();
    }

    public static function resolveLink(string $url, User $viewer): ?StarterKit
    {
        if (! self::enabled() || ! self::acceptableUrl($url)) {
            return null;
        }

        $kit = self::find($url);

        if ($kit) {
            self::refreshIfStale($kit, $viewer);
        } else {
            $kit = self::sync($url, null, true)['kit'];
        }

        if (! $kit || ! self::canView($kit, (int) $viewer->profile_id)) {
            return null;
        }

        self::markOpened($kit, (int) $viewer->profile_id);

        return $kit;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function searchResult(string $url, User $viewer, bool $resolveRemote): ?array
    {
        $viewerId = (int) $viewer->profile_id;
        $local = Helpers::validateLocalUrl($url);

        if (is_string($local)) {
            $path = (string) parse_url($local, PHP_URL_PATH);
            $kit = preg_match('#^/kits/(\d+)/?$#', $path, $match) ? StarterKitService::find($match[1]) : null;
        } else {
            $kit = $resolveRemote ? self::resolveLink($url, $viewer) : null;
        }

        if (! $kit || ! StarterKitService::canView($kit, $viewerId)) {
            return null;
        }

        return [
            ...StarterKitService::summary($kit, $viewerId),
            'account' => AccountService::get($kit->profile_id, true),
            'sync' => self::syncState($kit),
        ];
    }

    /**
     * @return array{kit: StarterKit|null, state: string}
     */
    public static function sync(string $url, ?StarterKit $existing = null, bool $quick = false): array
    {
        if (! self::acceptableUrl($url)) {
            return self::failed($existing);
        }

        $body = ActivityPubFetchService::get($url);

        if (! is_string($body)) {
            return self::failed($existing);
        }

        $parsed = self::parse(json_decode($body, true), $url);

        return $parsed ? self::store($parsed, $existing, $quick) : self::failed($existing);
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{kit: StarterKit|null, state: string}
     */
    public static function store(array $parsed, ?StarterKit $existing = null, bool $quick = false): array
    {
        $existing ??= StarterKit::query()->with('profile')->where('uri', $parsed['id'])->first();

        if ($existing && $existing->uri !== $parsed['id']) {
            return self::failed($existing);
        }

        $owner = self::fetchOwner($parsed['attributedTo'], $parsed['id']);

        if ($owner === false) {
            if ($existing) {
                self::purge($existing);
            }

            return ['kit' => null, 'state' => self::STATE_FAILED];
        }

        if (! $owner || ($existing && (int) $existing->profile_id !== (int) $owner->id)) {
            return self::failed($existing);
        }

        $items = self::items($parsed, $quick);

        if ($items === null) {
            return self::failed($existing);
        }

        $hash = self::fingerprint($parsed, $items);

        if ($existing && $existing->remote_hash === $hash) {
            self::touch($existing);

            return ['kit' => $existing, 'state' => self::STATE_UNCHANGED];
        }

        if (! $existing && StarterKit::query()->where('profile_id', $owner->id)->whereNotNull('uri')->count() >= self::MAX_PER_ACTOR) {
            return ['kit' => null, 'state' => self::STATE_FAILED];
        }

        $kit = $existing ?? new StarterKit;

        if (! $kit->exists) {
            $kit->id = SnowflakeService::next();
            $kit->layout = StarterKit::LAYOUT_CARDS;
            $kit->created_at = self::date($parsed['published']) ?? now();
        }

        $remoteSensitive = (bool) $parsed['sensitive'];

        $kit->profile_id = $owner->id;
        $kit->uri = $parsed['id'];
        $kit->remote_url = $parsed['url'] ?? $parsed['id'];
        $kit->domain = strtolower((string) parse_url($parsed['id'], PHP_URL_HOST));
        $kit->name = self::clean($parsed['name'], 256) ?: 'Untitled';
        $kit->description = self::clean($parsed['summary'], 2048) ?: null;
        $kit->language = $parsed['language'];
        $kit->topic = $parsed['topic'];
        $kit->remote_sensitive = $remoteSensitive;
        $kit->sensitive = $remoteSensitive || $kit->staff_sensitive;
        $kit->discoverable = $parsed['discoverable'];
        $kit->remote_hash = $quick ? null : $hash;
        $kit->last_fetched_at = now();
        $kit->fetch_failed_at = null;
        $kit->save();
        $kit->setRelation('profile', $owner);

        self::syncItems($kit, $items, $quick);
        self::mirror($kit);
        self::dispatchResolve($kit);

        return ['kit' => $kit, 'state' => self::STATE_UPDATED];
    }

    public static function refresh(StarterKit $kit): void
    {
        $result = self::sync((string) $kit->uri, $kit);

        Cache::put(self::SYNC_KEY.$kit->id, ['state' => $result['kit'] ? $result['state'] : self::STATE_FAILED], self::SYNC_TTL);
    }

    /**
     * @return array{state: string, resolved: int, total: int, synced_at: string|null}|null
     */
    public static function refreshIfStale(StarterKit $kit, ?User $viewer): ?array
    {
        if (! $kit->isRemote()) {
            return null;
        }

        if ($viewer) {
            $cached = Cache::get(self::SYNC_KEY.$kit->id);
            $state = is_array($cached) ? ($cached['state'] ?? null) : null;

            if ($state !== self::STATE_CHECKING && self::stale($kit) && ! self::recentlyFailed($kit)) {
                Cache::put(self::SYNC_KEY.$kit->id, ['state' => self::STATE_CHECKING], self::SYNC_TTL);
                RefreshRemoteStarterKit::dispatch((int) $kit->id);
            } else {
                self::dispatchResolve($kit);
            }
        }

        return self::syncState($kit);
    }

    /**
     * @return array{state: string, resolved: int, total: int, synced_at: string|null}|null
     */
    public static function syncState(StarterKit $kit): ?array
    {
        if (! $kit->isRemote()) {
            return null;
        }

        $cached = Cache::get(self::SYNC_KEY.$kit->id);
        $state = is_array($cached) ? ($cached['state'] ?? self::STATE_IDLE) : self::STATE_IDLE;
        $resolved = RemoteStarterKitItem::query()->where('starter_kit_id', $kit->id)->whereNotNull('profile_id')->count();
        $pending = self::resolvableQuery($kit)->count();

        if ($state !== self::STATE_CHECKING && $pending > 0) {
            $state = self::STATE_FILLING;
        }

        return [
            'state' => $state,
            'resolved' => $resolved,
            'total' => $resolved + $pending,
            'synced_at' => StarterKitService::timestamp($kit->last_fetched_at),
        ];
    }

    public static function resolveBatch(StarterKit $kit): int
    {
        $rows = self::resolvableQuery($kit)->orderBy('position')->limit(self::RESOLVE_BATCH)->get();

        foreach ($rows as $row) {
            if ($row->stamp === null && ! self::expandItem($kit, $row)) {
                continue;
            }

            try {
                $profile = Helpers::profileFetch($row->uri);
            } catch (\Throwable) {
                $profile = null;
            }

            if ($profile instanceof Profile && $profile->status === null) {
                $row->profile_id = (int) $profile->id;
            } else {
                $row->attempts = $row->attempts + 1;
            }

            $row->save();
        }

        if ($rows->isNotEmpty()) {
            self::mirror($kit);
        }

        return self::resolvableQuery($kit)->count();
    }

    public static function dispatchResolve(StarterKit $kit): void
    {
        if (self::resolvableQuery($kit)->exists()) {
            ResolveRemoteStarterKitItems::dispatch((int) $kit->id);
        }
    }

    public static function mirror(StarterKit $kit): void
    {
        $rows = RemoteStarterKitItem::query()
            ->where('starter_kit_id', $kit->id)
            ->whereNotNull('profile_id')
            ->orderBy('position')
            ->get();
        $profiles = Profile::query()->whereIn('id', $rows->pluck('profile_id')->all() ?: [0])->get()->keyBy('id');
        $want = [];

        foreach ($rows as $row) {
            $profile = $profiles->get($row->profile_id);

            if ($profile && ! isset($want[$profile->id]) && self::consented($kit, $row, $profile)) {
                $want[(int) $profile->id] = count($want) + 1;
            }
        }

        $existing = StarterKitItem::query()->where('starter_kit_id', $kit->id)->get()->keyBy('profile_id');

        foreach ($want as $profileId => $position) {
            $item = $existing->get($profileId);

            if (! $item) {
                $item = new StarterKitItem;
                $item->id = SnowflakeService::next();
                $item->starter_kit_id = $kit->id;
                $item->profile_id = $profileId;
                $item->state = StarterKitItem::STATE_ACCEPTED;
            }

            if (! $item->exists || (int) $item->position !== $position || $item->state !== StarterKitItem::STATE_ACCEPTED) {
                $item->position = $position;
                $item->state = StarterKitItem::STATE_ACCEPTED;
                $item->save();
            }
        }

        $gone = $existing->keys()->map(fn ($id) => (int) $id)->diff(array_keys($want))->all();

        if ($gone !== []) {
            StarterKitItem::query()->where('starter_kit_id', $kit->id)->whereIn('profile_id', $gone)->delete();
        }
    }

    public static function stampRevoked(FeatureAuthorization $auth): void
    {
        $kit = StarterKit::query()->where('uri', $auth->collection_url)->first();

        if ($kit) {
            self::mirror($kit);
        }
    }

    public static function markOpened(StarterKit $kit, int $viewerId): void
    {
        if (! Cache::add(self::OPENED_KEY.$kit->id.':'.$viewerId, 1, now()->addDay())) {
            return;
        }

        StarterKit::query()->whereKey($kit->id)->update([
            'opens_count' => DB::raw('opens_count + 1'),
            'last_viewed_at' => now(),
        ]);
        $kit->opens_count = (int) $kit->opens_count + 1;
        $kit->last_viewed_at = now();
    }

    public static function linkActor(Profile $profile, array $actor): void
    {
        if ($profile->domain === null) {
            return;
        }

        $host = parse_url((string) ($actor['id'] ?? ''), PHP_URL_HOST);
        $url = self::sameHostUrl($actor['featuredCollections'] ?? null, $host);
        $row = RemoteCollectionActor::query()->where('profile_id', $profile->id)->first();

        if (! $url && (! $row || ! $row->kits_url)) {
            return;
        }

        $row ??= new RemoteCollectionActor(['profile_id' => $profile->id]);

        if ($row->kits_url !== $url) {
            $row->kits_url = $url;
            $row->kits_synced_at = null;
        }

        if ($row->isDirty() || ! $row->exists) {
            $row->save();
        }
    }

    public static function refreshActorIfStale(Profile $profile, ?User $viewer): bool
    {
        if (! $viewer || ! self::enabled() || $profile->domain === null || $profile->status !== null || ! self::domainAllowed($profile->domain)) {
            return false;
        }

        $key = self::ACTOR_KEY.$profile->id;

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

        if (! $row->kits_url || ($row->kits_synced_at && $row->kits_synced_at->gt(now()->subHours(self::STALE_HOURS)))) {
            return false;
        }

        Cache::put($key, 1, 120);
        RefreshRemoteActorKits::dispatch((int) $profile->id);

        return true;
    }

    public static function syncActor(Profile $profile): void
    {
        $row = RemoteCollectionActor::query()->where('profile_id', $profile->id)->first();

        try {
            if (! $row || ! $row->kits_url || $profile->domain === null || ! self::enabled()) {
                return;
            }

            $entries = self::listEntries($row->kits_url, self::MAX_PER_ACTOR);

            if ($entries === null) {
                return;
            }

            $host = parse_url((string) $profile->remote_url, PHP_URL_HOST);
            $seen = [];

            foreach ($entries as $entry) {
                $uri = is_array($entry) ? ($entry['id'] ?? null) : $entry;

                if (! is_string($uri) || ! self::sameHost($uri, $host)) {
                    continue;
                }

                $seen[] = $uri;
                $kit = StarterKit::query()->with('profile')->where('uri', $uri)->first();

                if ($kit && ! self::stale($kit)) {
                    continue;
                }

                $parsed = is_array($entry) ? self::parse($entry, $uri) : null;

                if ($parsed && ($parsed['orderedItems'] !== null || $parsed['first'] !== null)) {
                    self::store($parsed, $kit);
                } else {
                    self::sync($uri, $kit);
                }
            }

            if (count($entries) < self::MAX_PER_ACTOR) {
                StarterKit::query()
                    ->with('profile')
                    ->where('profile_id', $profile->id)
                    ->whereNotNull('uri')
                    ->whereNotIn('uri', $seen === [] ? [''] : $seen)
                    ->get()
                    ->each(fn (StarterKit $kit) => self::purge($kit));
            }

            $row->kits_synced_at = now();
            $row->save();
        } finally {
            Cache::forget(self::ACTOR_KEY.$profile->id);
        }
    }

    /**
     * @return SupportCollection<int, StarterKit>
     */
    public static function forProfile(Profile $profile, ?int $viewerId): SupportCollection
    {
        if (! self::enabled() || $profile->domain === null) {
            return collect();
        }

        return StarterKit::query()
            ->with('profile')
            ->where('profile_id', $profile->id)
            ->whereNotNull('uri')
            ->where('discoverable', true)
            ->whereNull('hidden_at')
            ->orderByDesc('created_at')
            ->limit(self::MAX_PER_ACTOR)
            ->get()
            ->filter(fn (StarterKit $kit) => self::canView($kit, $viewerId))
            ->values();
    }

    public static function featureId(StarterKit $kit, ?int $viewerId): ?string
    {
        if (! $viewerId || ! $kit->uri) {
            return null;
        }

        $id = FeatureAuthorization::query()->where('profile_id', $viewerId)->where('collection_url', $kit->uri)->where('state', FeatureAuthorization::STATE_APPROVED)->value('id');

        return $id ? (string) $id : null;
    }

    public static function purge(StarterKit $kit): void
    {
        $id = (int) $kit->id;

        DB::transaction(function () use ($id) {
            RemoteStarterKitItem::query()->where('starter_kit_id', $id)->delete();
            StarterKitItem::query()->where('starter_kit_id', $id)->delete();
            StarterKitReport::query()->where('starter_kit_id', $id)->delete();
            DB::table('starter_kit_follows')->where('starter_kit_id', $id)->delete();
            StarterKit::query()->whereKey($id)->delete();
        });

        StarterKitPickService::drop($id);
        Cache::forget(self::SYNC_KEY.$id);
    }

    public static function prune(int $days = self::PRUNE_DAYS): int
    {
        $cutoff = now()->subDays(max(1, $days));
        $count = 0;

        StarterKit::query()
            ->with('profile')
            ->whereNotNull('uri')
            ->whereNull('hidden_at')
            ->where('staff_sensitive', false)
            ->whereNotIn('id', StarterKitReport::query()->select('starter_kit_id')->where('open', true))
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNotNull('last_viewed_at')->where('last_viewed_at', '<', $cutoff))
                ->orWhere(fn ($w) => $w->whereNull('last_viewed_at')->where('created_at', '<', $cutoff)))
            ->chunkById(100, function ($kits) use (&$count) {
                foreach ($kits as $kit) {
                    self::purge($kit);
                    $count++;
                }
            });

        StarterKit::query()
            ->with('profile')
            ->whereNotNull('uri')
            ->chunkById(100, function ($kits) use (&$count) {
                foreach ($kits as $kit) {
                    if (! self::owner($kit)) {
                        self::purge($kit);
                        $count++;
                    }
                }
            });

        return $count;
    }

    public static function stale(StarterKit $kit): bool
    {
        return ! $kit->last_fetched_at || $kit->last_fetched_at->lt(now()->subHours(self::STALE_HOURS));
    }

    public static function recentlyFailed(StarterKit $kit): bool
    {
        return $kit->fetch_failed_at !== null && $kit->fetch_failed_at->gt(now()->subMinutes(self::RETRY_MINUTES));
    }

    /**
     * @return array{id: string, attributedTo: string, name: mixed, summary: mixed, language: string|null, topic: string|null, url: string|null, sensitive: bool, discoverable: bool, published: mixed, orderedItems: array<mixed>|null, first: mixed}|null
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

        return [
            'id' => $id,
            'attributedTo' => $owner,
            'name' => $doc['name'] ?? self::firstMapValue($doc['nameMap'] ?? null),
            'summary' => $doc['summary'] ?? self::firstMapValue($doc['summaryMap'] ?? null),
            'language' => self::language($doc['summaryMap'] ?? ($doc['nameMap'] ?? null)),
            'topic' => self::topic($doc['topic'] ?? null),
            'url' => is_string($url) && self::acceptableUrl($url) && self::sameHost($url, $host) ? $url : null,
            'sensitive' => (bool) ($doc['sensitive'] ?? false),
            'discoverable' => ! array_key_exists('discoverable', $doc) || (bool) $doc['discoverable'],
            'published' => $doc['published'] ?? null,
            'orderedItems' => is_array($doc['orderedItems'] ?? null) ? $doc['orderedItems'] : (is_array($doc['items'] ?? null) ? $doc['items'] : null),
            'first' => $doc['first'] ?? null,
        ];
    }

    /**
     * @param  array{id: string, orderedItems: array<mixed>|null, first: mixed}  $parsed
     * @return list<array{uri: string, stamp: string|null}>|null
     */
    public static function items(array $parsed, bool $quick = false): ?array
    {
        $out = [];
        $host = parse_url($parsed['id'], PHP_URL_HOST);
        $max = StarterKitService::ITEMS_CEILING;

        $add = function (array $items) use (&$out, $host, $max): bool {
            foreach ($items as $item) {
                $entry = self::itemEntry($item, $host);

                if ($entry && ! isset($out[$entry['uri']])) {
                    $out[$entry['uri']] = $entry;
                }

                if (count($out) >= $max) {
                    return false;
                }
            }

            return true;
        };

        if ($parsed['orderedItems'] !== null) {
            $add($parsed['orderedItems']);

            return array_values($out);
        }

        $next = $parsed['first'];

        for ($pages = 0; $next && $pages < self::MAX_PAGES; $pages++) {
            if (is_array($next) && (isset($next['orderedItems']) || isset($next['items']))) {
                $page = $next;
            } else {
                $link = is_array($next) ? ($next['id'] ?? null) : $next;

                if (! is_string($link) || ! self::sameHost($link, $host)) {
                    break;
                }

                $body = ActivityPubFetchService::fetchRequest($link);
                $page = is_string($body) ? json_decode($body, true) : null;

                if (! is_array($page)) {
                    return $pages === 0 ? null : array_values($out);
                }
            }

            $items = $page['orderedItems'] ?? ($page['items'] ?? []);

            if (! is_array($items) || ! $add($items) || $quick) {
                break;
            }

            $next = $page['next'] ?? null;
            $next = is_array($next) ? ($next['id'] ?? null) : $next;
        }

        return array_values($out);
    }

    /**
     * @return array{uri: string, stamp: string|null}|null
     */
    protected static function itemEntry(mixed $item, mixed $kitHost): ?array
    {
        if (is_string($item)) {
            return self::sameHost($item, $kitHost) && self::acceptableUrl($item) ? ['uri' => $item, 'stamp' => null] : null;
        }

        if (! is_array($item)) {
            return null;
        }

        $types = is_array($item['type'] ?? null) ? $item['type'] : [$item['type'] ?? null];

        if (! in_array(self::ITEM_TYPE, $types, true)) {
            return null;
        }

        $member = $item['featuredObject'] ?? null;
        $member = is_array($member) ? ($member['id'] ?? null) : $member;
        $stamp = $item['featureAuthorization'] ?? null;
        $stamp = is_array($stamp) ? ($stamp['id'] ?? null) : $stamp;

        if (! is_string($member) || ! is_string($stamp) || strlen($member) > 500 || strlen($stamp) > 500) {
            return null;
        }

        $memberHost = parse_url($member, PHP_URL_HOST);

        if (! is_string($memberHost) || ! self::sameHost($stamp, $memberHost) || ! str_starts_with(strtolower($member), 'https://')) {
            return null;
        }

        if (! Helpers::isLocalDomain($memberHost) && ! self::domainAllowed($memberHost)) {
            return null;
        }

        return ['uri' => $member, 'stamp' => $stamp];
    }

    /**
     * @param  list<array{uri: string, stamp: string|null}>  $items
     */
    protected static function syncItems(StarterKit $kit, array $items, bool $quick): void
    {
        $existing = RemoteStarterKitItem::query()->where('starter_kit_id', $kit->id)->get()->keyBy('uri_hash');
        $keep = [];

        foreach ($items as $position => $entry) {
            $hash = hash('sha256', $entry['uri']);
            $keep[$hash] = true;
            $row = $existing->get($hash);

            if ($row) {
                $row->position = $position;
                $row->stamp = $entry['stamp'] ?? $row->stamp;

                if ($row->isDirty()) {
                    $row->save();
                }

                continue;
            }

            RemoteStarterKitItem::query()->create([
                'starter_kit_id' => $kit->id,
                'position' => $position,
                'uri' => $entry['uri'],
                'uri_hash' => $hash,
                'stamp' => $entry['stamp'],
                'profile_id' => $entry['stamp'] !== null ? self::knownProfile($entry['uri'])?->id : null,
            ]);
        }

        if ($quick) {
            return;
        }

        $drop = $existing->filter(fn (RemoteStarterKitItem $row, string $hash) => ! isset($keep[$hash]))->pluck('id')->all();

        if ($drop !== []) {
            RemoteStarterKitItem::query()->whereIn('id', $drop)->delete();
        }
    }

    protected static function expandItem(StarterKit $kit, RemoteStarterKitItem $row): bool
    {
        $body = ActivityPubFetchService::fetchRequest($row->uri);
        $doc = is_string($body) ? json_decode($body, true) : null;
        $entry = is_array($doc) && self::sameHost((string) ($doc['id'] ?? ''), $kit->domain) ? self::itemEntry($doc, $kit->domain) : null;

        if (! $entry || $entry['stamp'] === null) {
            $row->delete();

            return false;
        }

        $hash = hash('sha256', $entry['uri']);

        if (RemoteStarterKitItem::query()->where('starter_kit_id', $kit->id)->where('uri_hash', $hash)->where('id', '!=', $row->id)->exists()) {
            $row->delete();

            return false;
        }

        $row->uri = $entry['uri'];
        $row->uri_hash = $hash;
        $row->stamp = $entry['stamp'];

        return true;
    }

    protected static function consented(StarterKit $kit, RemoteStarterKitItem $row, Profile $profile): bool
    {
        if ($profile->status !== null || $profile->deleted_at) {
            return false;
        }

        if ($profile->domain === null) {
            return FeatureAuthorization::query()
                ->where('profile_id', $profile->id)
                ->where('collection_url', $kit->uri)
                ->where('state', FeatureAuthorization::STATE_APPROVED)
                ->exists();
        }

        return $row->stamp !== null && self::sameHost($row->stamp, $profile->domain) && self::domainAllowed($profile->domain);
    }

    protected static function knownProfile(string $uri): ?Profile
    {
        $host = parse_url($uri, PHP_URL_HOST);

        if (is_string($host) && Helpers::isLocalDomain($host)) {
            return Helpers::getLocalProfile($uri);
        }

        return Profile::query()->where('remote_url', $uri)->whereNotNull('domain')->whereNull('status')->first();
    }

    protected static function resolvableQuery(StarterKit $kit)
    {
        return RemoteStarterKitItem::query()
            ->where('starter_kit_id', $kit->id)
            ->whereNull('profile_id')
            ->where('attempts', '<', self::MAX_ATTEMPTS);
    }

    /**
     * @return list<mixed>|null
     */
    protected static function listEntries(string $url, int $limit): ?array
    {
        $body = ActivityPubFetchService::fetchRequest($url);
        $doc = is_string($body) ? json_decode($body, true) : null;
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_array($doc) || ! is_string($doc['id'] ?? null) || ! self::sameHost($doc['id'], $host)) {
            return null;
        }

        $out = [];
        $page = $doc;

        for ($pages = 0; $pages < self::MAX_PAGES; $pages++) {
            $items = $page['orderedItems'] ?? ($page['items'] ?? null);

            if (is_array($items)) {
                foreach ($items as $item) {
                    $out[] = $item;

                    if (count($out) >= $limit) {
                        return $out;
                    }
                }
            }

            $next = $pages === 0 && ! is_array($items) ? ($doc['first'] ?? null) : ($page['next'] ?? null);

            if (is_array($next) && (isset($next['orderedItems']) || isset($next['items']))) {
                $page = $next;

                continue;
            }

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

        return $out;
    }

    protected static function fetchOwner(string $actor, string $id): Profile|false|null
    {
        if (! self::sameHost($actor, parse_url($id, PHP_URL_HOST))) {
            return false;
        }

        try {
            $profile = Helpers::profileFetch($actor);
        } catch (\Throwable) {
            $profile = null;
        }

        if (! $profile) {
            return null;
        }

        if ($profile->domain === null || $profile->status !== null || $profile->is_private) {
            return false;
        }

        return $profile;
    }

    /**
     * @return array{kit: StarterKit|null, state: string}
     */
    protected static function failed(?StarterKit $existing): array
    {
        if ($existing) {
            $existing->fetch_failed_at = now();
            $existing->timestamps = false;
            $existing->save();
            $existing->timestamps = true;
        }

        return ['kit' => $existing, 'state' => self::STATE_FAILED];
    }

    protected static function touch(StarterKit $kit): void
    {
        $kit->last_fetched_at = now();
        $kit->fetch_failed_at = null;
        $kit->timestamps = false;
        $kit->save();
        $kit->timestamps = true;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  list<array{uri: string, stamp: string|null}>  $items
     */
    protected static function fingerprint(array $parsed, array $items): string
    {
        return hash('sha256', (string) json_encode([
            $parsed['name'], $parsed['summary'], $parsed['language'], $parsed['topic'], $parsed['sensitive'], $parsed['discoverable'], $parsed['url'], $items,
        ]));
    }

    protected static function clean(mixed $value, int $limit): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = preg_replace('#<br\s*/?>|</p>\s*<p[^>]*>#i', "\n", $value) ?? $value;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);

        return mb_substr($text, 0, $limit);
    }

    protected static function firstMapValue(mixed $map): ?string
    {
        if (! is_array($map)) {
            return null;
        }

        foreach ($map as $value) {
            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    protected static function language(mixed $map): ?string
    {
        if (! is_array($map)) {
            return null;
        }

        foreach (array_keys($map) as $key) {
            if (is_string($key) && strlen($key) <= 8 && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,4})?$/', $key)) {
                return $key;
            }
        }

        return null;
    }

    protected static function topic(mixed $value): ?string
    {
        $name = is_array($value) ? ($value['name'] ?? null) : null;

        if (! is_string($name)) {
            return null;
        }

        $name = ltrim(trim($name), '#');

        return $name !== '' && mb_strlen($name) <= 100 && preg_match('/^[\p{L}\p{N}_]+$/u', $name) ? $name : null;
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

        foreach ($value as $entry) {
            if (is_array($entry) && is_string($entry['href'] ?? null) && ($entry['mediaType'] ?? 'text/html') === 'text/html') {
                return $entry['href'];
            }
        }

        return null;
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
