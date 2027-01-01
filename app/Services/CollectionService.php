<?php

namespace App\Services;

use App\Exceptions\CollectionException;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\CollectionItemRemoval;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Federation\FederationPolicy;
use App\Services\Media\FocalPoint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class CollectionService
{
    const CACHE_KEY = 'pf:services:collections-v1:';

    public const MAX_ITEMS_CEILING = 1000;

    public const MAX_COLLECTIONS_PER_POST = 10;

    public const POLICY_EVERYONE = 'everyone';

    public const POLICY_FOLLOWERS = 'followers';

    public const POLICY_NOBODY = 'nobody';

    public const AS_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public const POLICIES = [
        self::POLICY_EVERYONE,
        self::POLICY_FOLLOWERS,
        self::POLICY_NOBODY,
    ];

    public const COLLECTIBLE_TYPES = [
        'photo',
        'photo:album',
        'video',
        'video:album',
        'photo:video:album',
    ];

    private const string POLICY_CACHE_KEY = 'pf:services:collections:collect-policy:';

    private const int POLICY_CACHE_TTL = 86400;

    public static function getItems($id, $start = 0, $stop = 10)
    {
        if (self::count($id)) {
            return Redis::zrangebyscore(self::CACHE_KEY.'items:'.$id, $start, $stop);
        }

        return self::coldBootItems($id);
    }

    public static function addItem($id, $sid, $score)
    {
        return Redis::zadd(self::CACHE_KEY.'items:'.$id, $score, $sid);
    }

    public static function removeItem($id, $sid)
    {
        return Redis::zrem(self::CACHE_KEY.'items:'.$id, $sid);
    }

    public static function clearItems($id)
    {
        return Redis::del(self::CACHE_KEY.'items:'.$id);
    }

    public static function coldBootItems($id)
    {
        return CollectionItem::whereCollectionId($id)
            ->orderBy('order')
            ->get()
            ->each(function ($item) use ($id) {
                return self::addItem($id, $item->object_id, $item->order);
            })
            ->map(function ($item) {
                return (string) $item->object_id;
            })
            ->values()
            ->toArray();
    }

    public static function count($id)
    {
        $count = Redis::zcard(self::CACHE_KEY.'items:'.$id);
        if (! $count) {
            self::coldBootItems($id);
            $count = Redis::zcard(self::CACHE_KEY.'items:'.$id);
        }

        return $count;
    }

    public static function getCollection($id, ?int $viewerId = null)
    {
        $collection = Cache::remember(self::CACHE_KEY.'get:'.$id, 86400, function () use ($id) {
            $collection = Collection::find($id);
            if (! $collection || $collection->uri !== null) {
                return false;
            }
            $account = AccountService::get($collection->profile_id);
            if (! $account) {
                return false;
            }

            return [
                'id' => (string) $collection->id,
                'pid' => (string) $collection->profile_id,
                'visibility' => $collection->visibility,
                'title' => $collection->title,
                'description' => $collection->description,
                'thumb' => url('/storage/no-preview.png'),
                'url' => $collection->url(),
                'updated_at' => $collection->updated_at,
                'published_at' => $collection->published_at,
            ];
        });

        if ($collection) {
            $account = AccountService::get($collection['pid']);
            if (! $account) {
                return false;
            }
            $collection['avatar'] = $account['avatar'];
            $collection['username'] = $account['username'];
            $collection['thumb'] = self::getThumb($id, (int) $collection['pid'], $viewerId);
            $collection['post_count'] = self::count($id);
        }

        return $collection;
    }

    public static function setCollection($id, $collection)
    {
        $account = AccountService::get($collection->profile_id);
        if (! $account) {
            return false;
        }
        $res = [
            'id' => (string) $collection->id,
            'pid' => (string) $collection->profile_id,
            'visibility' => $collection->visibility,
            'title' => $collection->title,
            'description' => $collection->description,
            'thumb' => url('/storage/no-preview.png'),
            'url' => $collection->url(),
            'updated_at' => $collection->updated_at,
            'published_at' => $collection->published_at,
        ];
        Cache::put(self::CACHE_KEY.'get:'.$id, $res, 86400);
        $res['thumb'] = self::getThumb($id, (int) $collection->profile_id, (int) $collection->profile_id);
        $res['avatar'] = $account['avatar'];
        $res['username'] = $account['username'];
        $res['post_count'] = self::count($id);

        return $res;
    }

    public static function deleteCollection($id)
    {
        Redis::del(self::CACHE_KEY.'items:'.$id);
        Cache::forget(self::CACHE_KEY.'get:'.$id);
    }

    public static function getThumb($id, int $ownerId, ?int $viewerId = null)
    {
        $item = self::getItems($id, 0, 1);
        if (! $item) {
            return url('/storage/no-preview.png');
        }
        $status = StatusService::get($item[0]);
        $visible = self::filterVisible([$status], $ownerId, $viewerId, forCover: true);

        return $visible[0]['media_attachments'][0]['url'] ?? url('/storage/no-preview.png');
    }

    public static function maxItems(): int
    {
        $max = (int) config_cache('pixelfed.max_collection_length');

        if ($max < 1) {
            return self::MAX_ITEMS_CEILING;
        }

        return min($max, self::MAX_ITEMS_CEILING);
    }

    public static function cleanTitle(?string $value, int $max = 50): string
    {
        $text = self::plainText((string) $value);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return trim(mb_substr($text, 0, $max));
    }

    public static function cleanDescription(?string $value, int $max = 500): ?string
    {
        $text = self::plainText((string) $value);
        $text = (string) preg_replace('/[^\S\n]+/u', ' ', $text);
        $text = (string) preg_replace('/ ?\n ?/', "\n", $text);
        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
        $text = trim(mb_substr($text, 0, $max));

        return $text === '' ? null : $text;
    }

    public static function httpsUrl(mixed $value): ?string
    {
        return is_string($value)
            && strlen($value) <= 1000
            && str_starts_with(strtolower($value), 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            ? $value
            : null;
    }

    protected static function plainText(string $value): string
    {
        $text = mb_scrub($value, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", $text);
        $text = (string) preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}\x{FEFF}]/u', '', $text);

        return (string) preg_replace('/[^\P{Cc}\n\t]/u', '', $text);
    }

    public static function normalizeSort(?string $sort): string
    {
        return in_array($sort, Collection::SORTS, true) ? $sort : Collection::SORT_OLDEST;
    }

    public static function collectPolicy(int $profileId): string
    {
        return Cache::remember(
            self::POLICY_CACHE_KEY.$profileId,
            self::POLICY_CACHE_TTL,
            function () use ($profileId) {
                $profile = Profile::find($profileId);

                if (! $profile) {
                    return self::POLICY_EVERYONE;
                }

                $policy = $profile->domain !== null
                    ? $profile->can_collect
                    : $profile->user?->settings?->can_collect;

                return in_array($policy, self::POLICIES, true)
                    ? $policy
                    : self::POLICY_EVERYONE;
            }
        );
    }

    public static function interactionPolicy(Profile $profile): array
    {
        $uri = match (self::collectPolicy((int) $profile->id)) {
            self::POLICY_EVERYONE => self::AS_PUBLIC,
            self::POLICY_FOLLOWERS => $profile->permalink('/followers'),
            default => $profile->permalink(),
        };

        return [
            'canCollect' => [
                'automaticApproval' => [$uri],
            ],
        ];
    }

    public static function policyFromActor(array $actor): ?string
    {
        $policy = $actor['interactionPolicy']['canCollect'] ?? null;

        if (! is_array($policy)) {
            return null;
        }

        $automatic = $policy['automaticApproval'] ?? [];

        if (! is_array($automatic) || ! array_is_list($automatic)) {
            $automatic = [$automatic];
        }

        $uris = [];

        foreach ($automatic as $value) {
            $value = is_array($value) ? ($value['id'] ?? null) : $value;

            if (is_string($value) && $value !== '') {
                $uris[] = $value;
            }
        }

        if (array_intersect($uris, [self::AS_PUBLIC, 'as:Public', 'Public']) !== []) {
            return self::POLICY_EVERYONE;
        }

        $followers = FollowersSyncService::followersUrlFromActor($actor);

        if ($followers && in_array($followers, $uris, true)) {
            return self::POLICY_FOLLOWERS;
        }

        return self::POLICY_NOBODY;
    }

    public static function forgetCollectPolicy(int $profileId): void
    {
        Cache::forget(self::POLICY_CACHE_KEY.$profileId);
    }

    public static function policyAllows(int $authorId, int $collectorId): bool
    {
        if ($authorId === $collectorId) {
            return true;
        }

        return match (self::collectPolicy($authorId)) {
            self::POLICY_EVERYONE => true,
            self::POLICY_FOLLOWERS => (bool) FollowerService::follows((string) $collectorId, (string) $authorId),
            default => false,
        };
    }

    public static function collectError(Status $status, Profile $collector): ?string
    {
        if ($status->reblog_of_id || ! in_array($status->type, self::COLLECTIBLE_TYPES, true)) {
            return 'Only photo and video posts can be added to collections.';
        }

        if ((int) $status->profile_id === (int) $collector->id) {
            if (! in_array($status->scope, ['public', 'unlisted'], true)) {
                return 'Only public and unlisted posts can be added to collections.';
            }

            return null;
        }

        if ($status->scope !== 'public') {
            return 'Only public posts from other accounts can be added to collections.';
        }

        $author = $status->profile;

        if (! $author || $author->status !== null) {
            return 'This post is not available.';
        }

        if ($author->domain !== null) {
            $author = app(RemoteActorRefresher::class)->fresh($author);
        }

        if (self::blocksEither((int) $author->id, (int) $collector->id)) {
            return 'You cannot add this post to a collection.';
        }

        if ($author->domain !== null && in_array(strtolower($author->domain), self::domainBlocks((int) $collector->id), true)) {
            return 'You cannot add this post to a collection.';
        }

        return match (self::collectPolicy((int) $author->id)) {
            self::POLICY_EVERYONE => null,
            self::POLICY_FOLLOWERS => FollowerService::follows((string) $collector->id, (string) $author->id)
                ? null
                : 'Only followers of this account can add their posts to collections.',
            default => 'This account does not allow their posts to be added to collections.',
        };
    }

    public static function addStatus(Collection $collection, Status $status, Profile $collector): bool
    {
        if ((int) $collection->profile_id !== (int) $collector->id) {
            throw new CollectionException('Collection not found.', 404);
        }

        if ($error = self::collectError($status, $collector)) {
            throw new CollectionException($error, 422);
        }

        if (CollectionItemRemoval::whereCollectionId($collection->id)->whereStatusId($status->id)->exists()) {
            throw new CollectionException('The author removed this post from this collection.', 403);
        }

        try {
            $added = DB::transaction(function () use ($collection, $status) {
                Collection::whereKey($collection->id)->lockForUpdate()->first();

                if (CollectionItem::whereCollectionId($collection->id)->whereObjectId($status->id)->exists()) {
                    return null;
                }

                $max = self::maxItems();

                if (CollectionItem::whereCollectionId($collection->id)->count() >= $max) {
                    throw new CollectionException('This collection is full. Collections can have up to '.$max.' posts.', 422);
                }

                $last = CollectionItem::whereCollectionId($collection->id)->max('order');

                return CollectionItem::create([
                    'collection_id' => $collection->id,
                    'object_type' => Status::class,
                    'object_id' => $status->id,
                    'order' => $last === null ? 0 : ((int) $last + 1),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            return false;
        }

        if (! $added) {
            return false;
        }

        self::markUpdated($collection);
        CollectionFederationService::itemAdded($collection, $status);
        CollectionNotificationService::notify($added, $status, $collector);

        return true;
    }

    public static function addStatusToCollections(Status $status, Profile $collector, array $collectionIds): array
    {
        $ids = collect($collectionIds)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(self::MAX_COLLECTIONS_PER_POST)
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return Collection::whereProfileId($collector->id)
            ->whereIn('id', $ids->all())
            ->get()
            ->filter(function (Collection $collection) use ($status, $collector) {
                try {
                    self::addStatus($collection, $status, $collector);

                    return true;
                } catch (CollectionException $e) {
                    return false;
                }
            })
            ->map(fn (Collection $collection) => (string) $collection->id)
            ->values()
            ->all();
    }

    public static function removeStatus(Collection $collection, int $statusId): bool
    {
        $removed = DB::transaction(function () use ($collection, $statusId) {
            Collection::whereKey($collection->id)->lockForUpdate()->first();

            $item = CollectionItem::whereCollectionId($collection->id)
                ->whereObjectId($statusId)
                ->first();

            if (! $item) {
                return false;
            }

            $order = $item->order;
            CollectionNotificationService::forget($item);
            $item->delete();

            if ($order !== null) {
                CollectionItem::whereCollectionId($collection->id)
                    ->where('order', '>', $order)
                    ->decrement('order');
            }

            return true;
        });

        if ($removed) {
            self::markUpdated($collection);

            if ($collection->uri === null && ($status = Status::query()->find($statusId))) {
                CollectionFederationService::itemRemoved($collection, $status);
            }
        }

        return $removed;
    }

    public static function removeByAuthor(Collection $collection, Status $status): bool
    {
        if ((int) $collection->profile_id === (int) $status->profile_id) {
            return self::removeStatus($collection, (int) $status->id);
        }

        CollectionItemRemoval::firstOrCreate([
            'collection_id' => $collection->id,
            'status_id' => $status->id,
        ], [
            'profile_id' => $status->profile_id,
        ]);

        $removed = self::removeStatus($collection, (int) $status->id);

        if ($collection->uri !== null) {
            CollectionFederationService::authorRemove($collection, $status);
        }

        return $removed;
    }

    public static function destroy(Collection $collection): void
    {
        $id = $collection->id;

        if (PostCollectionService::federates($collection)) {
            CollectionFederationService::deleted($collection);
        }

        CollectionItem::query()->where('collection_id', $id)->get()->each(fn (CollectionItem $item) => CollectionNotificationService::forget($item));

        DB::transaction(function () use ($collection) {
            $collection->items()->delete();
            $collection->removals()->delete();
            $collection->delete();
        });

        self::deleteCollection($id);
    }

    protected static function markUpdated(Collection $collection): void
    {
        $collection->updated_at = now();
        $collection->save();

        self::deleteCollection($collection->id);
    }

    public static function canView(Collection $collection, ?User $viewer): bool
    {
        $ownerId = (int) $collection->profile_id;

        if ($viewer && (int) $viewer->profile_id === $ownerId) {
            return true;
        }

        if ($viewer && $viewer->is_admin) {
            return true;
        }

        if ($collection->visibility === 'draft' || $collection->published_at === null) {
            return false;
        }

        if (! $viewer && SensitiveProfileService::has($ownerId)) {
            return false;
        }

        $owner = AccountService::get($ownerId, true);

        if (! $owner) {
            return false;
        }

        if ($collection->uri !== null && ! FederationPolicy::allows(self::accountDomain($owner))) {
            return false;
        }

        if ($viewer && self::blocks($ownerId, (int) $viewer->profile_id)) {
            return false;
        }

        $follows = $viewer && FollowerService::follows((string) $viewer->profile_id, (string) $ownerId);

        return match ($collection->visibility) {
            'private' => $follows,
            'public' => empty($owner['locked']) || $follows,
            default => false,
        };
    }

    public static function filterVisible(iterable $statuses, int $ownerId, ?int $viewerId = null, bool $forCover = false): array
    {
        $authorAllowed = [];
        $hiddenAuthors = [];
        $viewerFilters = $viewerId ? array_map('intval', UserFilterService::filters($viewerId)) : [];
        $viewerDomains = $viewerId ? self::domainBlocks($viewerId) : [];

        $res = [];

        foreach ($statuses as $status) {
            if (! $status || ! isset($status['account']['id']) || empty($status['media_attachments'])) {
                continue;
            }

            if (($forCover || $viewerId === null) && (LocalOnlyService::status($status) || SensitiveProfileService::has($status['account']['id']))) {
                continue;
            }

            $visibility = $status['visibility'] ?? null;
            $authorId = (int) $status['account']['id'];

            if ($authorId === $ownerId) {
                if (! in_array($visibility, ['public', 'unlisted'], true)) {
                    continue;
                }
            } else {
                if ($visibility !== 'public') {
                    continue;
                }

                if (! isset($authorAllowed[$authorId])) {
                    $authorAllowed[$authorId] = ! self::blocksEither($authorId, $ownerId)
                        && self::policyAllows($authorId, $ownerId);
                }

                if (! $authorAllowed[$authorId]) {
                    continue;
                }
            }

            $privacyViewerId = $forCover && $authorId !== $ownerId ? 0 : (int) $viewerId;
            if (($viewerId || $authorId !== $ownerId) && StatusService::behindPrivateAccount($status, $privacyViewerId)) {
                continue;
            }

            if ($viewerId && $viewerId !== $authorId) {
                $hiddenAuthors[$authorId] ??= in_array($authorId, $viewerFilters, true) || self::blocks($authorId, $viewerId);
                if ($hiddenAuthors[$authorId]) {
                    continue;
                }

                $domain = self::accountDomain($status['account']);

                if ($domain && in_array($domain, $viewerDomains, true)) {
                    continue;
                }
            }

            $res[] = $status;
        }

        return $res;
    }

    public static function toApi(Collection $collection, ?int $viewerId = null, ?int $postCount = null, int $previewCount = 0): ?array
    {
        $account = AccountService::get($collection->profile_id, true);

        if (! $account) {
            return null;
        }

        $isOwner = $viewerId !== null && $viewerId === (int) $collection->profile_id;
        $covers = self::covers($collection, max(1, $previewCount), $viewerId);

        return [
            'id' => (string) $collection->id,
            'title' => $collection->title,
            'description' => $collection->description,
            'visibility' => $collection->visibility,
            'sort' => self::normalizeSort($collection->sort),
            'sensitive' => (bool) $collection->is_nsfw,
            'post_count' => $postCount ?? CollectionItem::whereCollectionId($collection->id)->count(),
            'max_posts' => self::maxItems(),
            'thumbnail' => $covers[0] ?? null,
            ...($previewCount > 0 ? ['previews' => $covers] : []),
            'url' => $collection->url(),
            'remote' => $collection->uri !== null,
            'remote_url' => $collection->uri !== null ? (self::httpsUrl($collection->remote_url) ?? self::httpsUrl($collection->uri)) : null,
            'domain' => $collection->uri !== null ? parse_url($collection->uri, PHP_URL_HOST) : null,
            'total_items' => $collection->uri !== null ? $collection->total_items : null,
            'is_owner' => $isOwner,
            'pinned' => $isOwner && in_array((string) $collection->id, ProfileDisplayService::forProfile((int) $collection->profile_id)['pinned_collections'], true),
            'account' => $account,
            'published_at' => self::timestamp($collection->published_at),
            'created_at' => self::timestamp($collection->created_at),
            'updated_at' => self::timestamp($collection->updated_at),
        ];
    }

    public static function toApiMany(iterable $collections, ?int $viewerId = null): array
    {
        $collections = collect($collections);

        if ($collections->isEmpty()) {
            return [];
        }

        $counts = CollectionItem::whereIn('collection_id', $collections->pluck('id')->all())
            ->groupBy('collection_id')
            ->selectRaw('collection_id, count(*) as aggregate')
            ->pluck('aggregate', 'collection_id');

        return $collections
            ->map(fn (Collection $collection) => self::toApi($collection, $viewerId, (int) ($counts[$collection->id] ?? 0)))
            ->filter()
            ->values()
            ->all();
    }

    public static function thumbnail(Collection $collection, ?int $viewerId = null): ?array
    {
        return self::covers($collection, 1, $viewerId)[0] ?? null;
    }

    /**
     * @return list<array{status_id: string, type: string|null, url: string|null, preview_url: string|null, blurhash: string|null, focus: array{x: float, y: float}|null, sensitive: bool}>
     */
    public static function covers(Collection $collection, int $count, ?int $viewerId = null): array
    {
        $direction = self::normalizeSort($collection->sort) === Collection::SORT_RECENT ? 'desc' : 'asc';

        $statuses = CollectionItem::whereCollectionId($collection->id)
            ->orderBy('order', $direction)
            ->orderBy('id', $direction)
            ->limit(max(10, $count * 3))
            ->pluck('object_id')
            ->map(fn ($id) => StatusService::get($id, false));

        $visible = self::filterVisible($statuses, (int) $collection->profile_id, $viewerId, forCover: true);

        return array_values(array_map(function (array $status) {
            $media = $status['media_attachments'][0];

            return [
                'status_id' => (string) $status['id'],
                'type' => $media['type'] ?? null,
                'url' => $media['url'] ?? null,
                'preview_url' => $media['preview_url'] ?? null,
                'blurhash' => $media['blurhash'] ?? null,
                'focus' => FocalPoint::fromPayload($media),
                'sensitive' => ! empty($status['sensitive']),
            ];
        }, array_slice($visible, 0, $count)));
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public static function pinnedFor(int $profileId, array $ids, ?int $viewerId = null): array
    {
        if ($ids === []) {
            return [];
        }

        $collections = Collection::query()
            ->where('profile_id', $profileId)
            ->whereIn('id', $ids)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->get()
            ->keyBy(fn (Collection $collection) => (string) $collection->id);

        $res = [];

        foreach ($ids as $id) {
            $collection = $collections->get($id);
            $item = $collection ? self::toApi($collection, $viewerId, previewCount: 4) : null;

            if (! $item || ! $item['thumbnail'] || $item['post_count'] < 1) {
                continue;
            }

            $res[] = $item;
        }

        return $res;
    }

    public static function blocks(int $profileId, int $targetId): bool
    {
        $blocks = UserFilterService::blocks($profileId);

        return $blocks && in_array($targetId, array_map('intval', $blocks), true);
    }

    public static function blocksEither(int $a, int $b): bool
    {
        return self::blocks($a, $b) || self::blocks($b, $a);
    }

    public static function blocksDomain(int $profileId, ?string $domain): bool
    {
        return $domain !== null && in_array(strtolower($domain), self::domainBlocks($profileId), true);
    }

    protected static function domainBlocks(int $profileId): array
    {
        return array_map('strtolower', UserFilterService::domainBlocks($profileId) ?: []);
    }

    protected static function accountDomain(array $account): ?string
    {
        if (! empty($account['local'])) {
            return null;
        }

        $acct = (string) ($account['acct'] ?? '');
        $at = strrpos($acct, '@');

        return $at === false ? null : strtolower(substr($acct, $at + 1));
    }

    public static function timestamp($value): ?string
    {
        if (! $value) {
            return null;
        }

        $date = $value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        return $date->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
