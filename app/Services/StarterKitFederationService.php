<?php

namespace App\Services;

use App\Models\FeatureAuthorization;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class StarterKitFederationService
{
    public const string AS_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public const int PAGE_SIZE = 5;

    public const array CONTEXT_TERMS = [
        'toot' => 'http://joinmastodon.org/ns#',
        'discoverable' => 'toot:discoverable',
        'sensitive' => 'as:sensitive',
        'Hashtag' => 'as:Hashtag',
        'FeaturedCollection' => 'https://w3id.org/fep/7aa9#FeaturedCollection',
        'FeaturedItem' => 'https://w3id.org/fep/7aa9#FeaturedItem',
        'FeatureRequest' => 'https://w3id.org/fep/7aa9#FeatureRequest',
        'FeatureAuthorization' => 'https://w3id.org/fep/7aa9#FeatureAuthorization',
        'topic' => ['@id' => 'https://w3id.org/fep/7aa9#topic', '@type' => '@id'],
        'featuredObject' => ['@id' => 'https://w3id.org/fep/7aa9#featuredObject', '@type' => '@id'],
        'featureAuthorization' => ['@id' => 'https://w3id.org/fep/7aa9#featureAuthorization', '@type' => '@id'],
    ];

    public const array ACTOR_CONTEXT_TERMS = [
        'featuredCollections' => ['@id' => 'https://w3id.org/fep/7aa9#featuredCollections', '@type' => '@id'],
    ];

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled');
    }

    /**
     * @return array<int, mixed>
     */
    public static function context(): array
    {
        return ['https://www.w3.org/ns/activitystreams', self::CONTEXT_TERMS];
    }

    public static function id(StarterKit|int|string $kit): string
    {
        return url('/kits/'.($kit instanceof StarterKit ? $kit->id : $kit));
    }

    public static function itemId(StarterKitItem $item): string
    {
        return self::id($item->starter_kit_id).'/items/'.$item->id;
    }

    public static function collectionsUrl(Profile $profile): string
    {
        return $profile->permalink('/featured_collections');
    }

    public static function memberUri(Profile $profile): ?string
    {
        return $profile->domain === null ? $profile->permalink() : $profile->remote_url;
    }

    public static function owner(StarterKit $kit): ?Profile
    {
        $owner = $kit->profile;

        return $owner && $owner->domain === null && $owner->status === null && ! $owner->deleted_at ? $owner : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(StarterKit $kit, bool $withContext = true): array
    {
        $owner = $kit->profile;
        $items = StarterKitItem::query()
            ->with('profile')
            ->where('starter_kit_id', $kit->id)
            ->where('state', StarterKitItem::STATE_ACCEPTED)
            ->orderBy('position')
            ->get()
            ->map(fn (StarterKitItem $item) => self::itemObject($item))
            ->filter()
            ->values()
            ->all();

        $doc = [
            'id' => self::id($kit),
            'type' => 'FeaturedCollection',
            'name' => $kit->name,
            'attributedTo' => $owner ? $owner->permalink() : null,
            'url' => $kit->url(),
            'sensitive' => (bool) $kit->sensitive,
            'discoverable' => (bool) $kit->discoverable,
            'published' => self::date($kit->created_at),
            'updated' => self::date($kit->updated_at ?? $kit->created_at),
            'totalItems' => count($items),
            'orderedItems' => $items,
        ];

        if ($kit->description !== null && $kit->description !== '') {
            $doc['summary'] = $kit->description;

            if ($kit->language) {
                $doc['summaryMap'] = [$kit->language => $kit->description];
            }
        }

        if ($kit->topic) {
            $doc['topic'] = [
                'type' => 'Hashtag',
                'href' => config('routes.hashtag.base').$kit->topic,
                'name' => '#'.$kit->topic,
            ];
        }

        return $withContext ? ['@context' => self::context(), ...$doc] : $doc;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function itemObject(StarterKitItem $item, bool $withContext = false): ?array
    {
        $member = $item->profile;

        if (! $member || $member->status !== null) {
            return null;
        }

        $stamp = self::stampUrl($item, $member);

        if (! $stamp) {
            return null;
        }

        $object = [
            'id' => self::itemId($item),
            'type' => 'FeaturedItem',
            'featuredObject' => self::memberUri($member),
            'featureAuthorization' => $stamp,
            'published' => self::date($item->created_at),
        ];

        return $withContext ? ['@context' => self::context(), ...$object] : $object;
    }

    public static function stampUrl(StarterKitItem $item, Profile $member): ?string
    {
        if ($member->domain !== null) {
            return $item->approval_uri;
        }

        if (! $item->feature_authorization_id) {
            return null;
        }

        $auth = FeatureAuthorization::query()->find($item->feature_authorization_id);

        return $auth && $auth->isApproved() ? $auth->permalink() : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function collectionsDocument(Profile $profile, ?int $page): ?array
    {
        if ($page !== null && $page < 1) {
            return null;
        }

        $query = StarterKit::query()
            ->where('profile_id', $profile->id)
            ->where('discoverable', true)
            ->whereNull('hidden_at')
            ->when(! StarterKitService::enabled(), fn ($q) => $q->whereRaw('1 = 0'));
        $total = (clone $query)->count();
        $base = self::collectionsUrl($profile);

        if ($page === null) {
            return [
                '@context' => self::context(),
                'id' => $base,
                'type' => 'Collection',
                'totalItems' => $total,
                'first' => $base.'?page=1',
            ];
        }

        $kits = $query->orderByDesc('id')->skip(($page - 1) * self::PAGE_SIZE)->take(self::PAGE_SIZE)->get();

        if ($page > 1 && $kits->isEmpty()) {
            return null;
        }

        $doc = [
            '@context' => self::context(),
            'id' => $base.'?page='.$page,
            'type' => 'CollectionPage',
            'totalItems' => $total,
            'partOf' => $base,
            'items' => $kits->map(fn (StarterKit $kit) => self::document($kit, false))->values()->all(),
        ];

        if ($page * self::PAGE_SIZE < $total) {
            $doc['next'] = $base.'?page='.($page + 1);
        }

        if ($page > 1) {
            $doc['prev'] = $base.'?page='.($page - 1);
        }

        return $doc;
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    public static function response(array $doc): JsonResponse
    {
        return response()
            ->json($doc, 200, ['Vary' => 'Accept'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ->header('Content-Type', 'application/activity+json');
    }

    public static function kitAdded(StarterKit $kit): void
    {
        $owner = self::owner($kit);

        if (! $owner || ! self::enabled()) {
            return;
        }

        self::send($owner, [
            '@context' => self::context(),
            'id' => self::id($kit).'#add/'.now()->getTimestampMs(),
            'type' => 'Add',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'target' => self::collectionsUrl($owner),
            'object' => self::document($kit, false),
        ], self::inboxes($kit, $owner));
    }

    public static function kitUpdated(StarterKit $kit): void
    {
        $owner = self::owner($kit);

        if (! $owner || ! self::enabled() || $kit->hidden_at) {
            return;
        }

        self::send($owner, [
            '@context' => self::context(),
            'id' => self::id($kit).'#updates/'.now()->getTimestampMs(),
            'type' => 'Update',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'object' => self::document($kit, false),
        ], self::inboxes($kit, $owner));
    }

    /**
     * @param  list<string>  $memberInboxes
     */
    public static function kitRemoved(StarterKit $kit, array $memberInboxes): void
    {
        $owner = self::owner($kit);

        if (! $owner || ! self::enabled()) {
            return;
        }

        self::send($owner, [
            '@context' => self::context(),
            'id' => self::id($kit).'#remove/'.now()->getTimestampMs(),
            'type' => 'Remove',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'target' => self::collectionsUrl($owner),
            'object' => self::id($kit),
        ], [...self::followerInboxes($owner), ...$memberInboxes]);
    }

    public static function itemAdded(StarterKitItem $item): void
    {
        $kit = $item->kit;
        $owner = $kit ? self::owner($kit) : null;
        $object = self::itemObject($item);

        if (! $owner || ! $object || ! self::enabled() || $kit->hidden_at) {
            return;
        }

        self::send($owner, [
            '@context' => self::context(),
            'id' => self::itemId($item).'#add/'.now()->getTimestampMs(),
            'type' => 'Add',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'target' => self::id($kit),
            'object' => $object,
        ], self::inboxes($kit, $owner));
    }

    public static function itemRemoved(StarterKitItem $item, StarterKit $kit): void
    {
        $owner = self::owner($kit);

        if (! $owner || ! self::enabled() || $kit->hidden_at) {
            return;
        }

        $member = $item->profile;
        $extra = $member && $member->domain !== null ? array_filter([$member->sharedInbox ?: $member->inbox_url]) : [];

        self::send($owner, [
            '@context' => self::context(),
            'id' => self::itemId($item).'#remove/'.now()->getTimestampMs(),
            'type' => 'Remove',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'target' => self::id($kit),
            'object' => self::itemId($item),
        ], [...self::inboxes($kit, $owner), ...$extra]);
    }

    public static function requestActivity(StarterKitItem $item): ?array
    {
        $kit = $item->kit;
        $owner = $kit ? self::owner($kit) : null;
        $member = $item->profile;

        if (! $owner || ! $member || $member->domain === null || ! $item->activity_uri) {
            return null;
        }

        return [
            '@context' => self::context(),
            'id' => $item->activity_uri,
            'type' => 'FeatureRequest',
            'actor' => $owner->permalink(),
            'to' => [$member->remote_url],
            'object' => $member->remote_url,
            'instrument' => self::id($kit),
        ];
    }

    public static function requestFeature(StarterKitItem $item): void
    {
        $activity = self::requestActivity($item);
        $member = $item->profile;
        $inbox = $member ? ($member->inbox_url ?: $member->sharedInbox) : null;

        $kit = $item->kit;

        if (! $activity || ! $inbox || ! self::enabled() || ! $kit || $kit->hidden_at) {
            return;
        }

        $owner = self::owner($kit);

        if ($owner) {
            self::send($owner, $activity, [$inbox]);
        }
    }

    /**
     * @return list<string>
     */
    public static function memberInboxes(StarterKit $kit): array
    {
        return StarterKitItem::query()
            ->with('profile')
            ->where('starter_kit_id', $kit->id)
            ->whereIn('state', [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED])
            ->get()
            ->map(fn (StarterKitItem $item) => $item->profile && $item->profile->domain !== null ? ($item->profile->sharedInbox ?: $item->profile->inbox_url) : null)
            ->filter(fn ($inbox) => is_string($inbox) && $inbox !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    protected static function inboxes(StarterKit $kit, Profile $owner): array
    {
        return array_values(array_unique([...self::followerInboxes($owner), ...self::memberInboxes($kit)]));
    }

    /**
     * @return list<string>
     */
    protected static function followerInboxes(Profile $owner): array
    {
        return array_values(array_filter((array) FollowerService::audience($owner->id), fn ($inbox) => is_string($inbox) && $inbox !== ''));
    }

    /**
     * @param  array<string, mixed>  $activity
     * @param  list<string>  $inboxes
     */
    protected static function send(Profile $from, array $activity, array $inboxes): void
    {
        $inboxes = array_values(array_unique(array_filter($inboxes, fn (string $inbox) => $inbox !== '')));

        if ($inboxes === []) {
            return;
        }

        ActivityPubFanoutService::dispatch($from, $activity, $inboxes);
    }

    protected static function date(?Carbon $date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
