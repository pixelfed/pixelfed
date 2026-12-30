<?php

namespace App\Services;

use App\Jobs\CollectionPipeline\DeliverCollectionUpdate;
use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Models\Collection;
use App\Models\Profile;
use App\Models\Status;
use Illuminate\Support\Facades\Redis;

class CollectionFederationService
{
    public const string AS_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public const int BURST_LIMIT = 10;

    public const int UPDATE_DELAY = 60;

    private const string BURST_KEY = 'pf:services:collection-federation:adds:';

    /** @var array<int, true> */
    private static array $quiet = [];

    public static function quietly(Collection $collection, callable $callback): mixed
    {
        self::$quiet[(int) $collection->id] = true;

        try {
            return $callback();
        } finally {
            unset(self::$quiet[(int) $collection->id]);
        }
    }

    public static function created(Collection $collection): void
    {
        $object = self::object($collection);

        if ($object) {
            self::toFollowers($collection, 'Create', $object, '#create/');
        }
    }

    public static function updated(Collection $collection): void
    {
        if (PostCollectionService::federates($collection)) {
            DeliverCollectionUpdate::dispatch((int) $collection->id)->delay(now()->addSeconds(self::UPDATE_DELAY));
        }
    }

    public static function deliverUpdate(Collection $collection): void
    {
        $object = self::object($collection);

        if ($object) {
            self::toFollowers($collection, 'Update', $object, '#update/');
        }
    }

    public static function deleted(Collection $collection): void
    {
        $owner = self::owner($collection);

        if (! $owner) {
            return;
        }

        $id = PostCollectionService::id($collection);

        self::send($owner, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $id.'#delete/'.now()->getTimestampMs(),
            'type' => 'Delete',
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'cc' => [$owner->permalink('/followers')],
            'object' => ['id' => $id, 'type' => 'Tombstone'],
        ], self::followerInboxes($owner));
    }

    public static function itemAdded(Collection $collection, Status $status): void
    {
        self::item('Add', $collection, $status);
    }

    public static function itemRemoved(Collection $collection, Status $status): void
    {
        self::item('Remove', $collection, $status);
    }

    public static function authorRemove(Collection $collection, Status $status): void
    {
        if (! PostCollectionService::enabled() || $collection->uri === null) {
            return;
        }

        $author = $status->profile;
        $owner = $collection->profile;

        if (! $author || $author->domain !== null || ! $owner || $owner->domain === null) {
            return;
        }

        $inbox = $owner->inbox_url ?: $owner->sharedInbox;

        if (! is_string($inbox) || $inbox === '') {
            return;
        }

        self::send($author, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $author->permalink('#collections/remove/'.$collection->id.'/'.$status->id.'/'.now()->getTimestampMs()),
            'type' => 'Remove',
            'actor' => $author->permalink(),
            'object' => $status->url(),
            'target' => $collection->uri,
            'to' => [$owner->remote_url],
        ], [$inbox]);
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public static function pinsChanged(int $profileId, array $before, array $after): void
    {
        if (! PostCollectionService::enabled() || $before === $after) {
            return;
        }

        $owner = Profile::query()->whereNull('domain')->find($profileId);

        if (! $owner || ! PostCollectionService::profileFederates($owner)) {
            return;
        }

        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if ($added === [] && $removed === []) {
            FederateActorUpdate::dispatch((int) $owner->id);

            return;
        }

        $inboxes = self::followerInboxes($owner);
        $target = PostCollectionService::actorProperties($owner)['pinnedCollections'];

        foreach (['Add' => $added, 'Remove' => $removed] as $type => $ids) {
            foreach ($ids as $id) {
                $collection = Collection::query()->where('profile_id', $owner->id)->whereNull('uri')->find($id);

                if ($type === 'Add' && (! $collection || ! PostCollectionService::federates($collection))) {
                    continue;
                }

                self::send($owner, [
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => $target.'#'.strtolower($type).'/'.$id.'/'.now()->getTimestampMs(),
                    'type' => $type,
                    'actor' => $owner->permalink(),
                    'object' => PostCollectionService::id($id),
                    'target' => $target,
                    'to' => [self::AS_PUBLIC],
                    'cc' => [$owner->permalink('/followers')],
                ], $inboxes);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function object(Collection $collection): ?array
    {
        if (! PostCollectionService::federates($collection)) {
            return null;
        }

        $doc = PostCollectionService::document($collection);

        if (! $doc) {
            return null;
        }

        unset($doc['@context'], $doc['orderedItems'], $doc['last']);
        $doc['first'] = $doc['id'].'?page=1';

        return $doc;
    }

    protected static function item(string $type, Collection $collection, Status $status): void
    {
        if ($status->local_only || ! PostCollectionService::federates($collection)) {
            return;
        }

        $owner = self::owner($collection);

        if (! $owner) {
            return;
        }

        $author = $status->profile;
        $authorInbox = $author && $author->domain !== null ? ($author->sharedInbox ?: $author->inbox_url) : null;
        $followers = ! isset(self::$quiet[(int) $collection->id]) && ($type === 'Remove' || self::withinBurst($collection));

        if (! $followers && $type === 'Add') {
            self::updated($collection);
        }

        $inboxes = array_values(array_filter([
            ...($followers ? self::followerInboxes($owner) : []),
            $authorInbox,
        ], fn ($inbox) => is_string($inbox) && $inbox !== ''));

        if ($inboxes === []) {
            return;
        }

        $id = PostCollectionService::id($collection);

        self::send($owner, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $id.'#'.strtolower($type).'/'.$status->id.'/'.now()->getTimestampMs(),
            'type' => $type,
            'actor' => $owner->permalink(),
            'object' => $status->url(),
            'target' => $id,
            'to' => [self::AS_PUBLIC],
            'cc' => array_values(array_filter([$owner->permalink('/followers'), $author?->permalink()])),
        ], $inboxes);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    protected static function toFollowers(Collection $collection, string $type, array $object, string $suffix): void
    {
        $owner = self::owner($collection);

        if (! $owner) {
            return;
        }

        self::send($owner, [
            '@context' => PostCollectionService::context(),
            'id' => $object['id'].$suffix.now()->getTimestampMs(),
            'type' => $type,
            'actor' => $owner->permalink(),
            'to' => [self::AS_PUBLIC],
            'cc' => [$owner->permalink('/followers')],
            'object' => $object,
        ], self::followerInboxes($owner));
    }

    protected static function withinBurst(Collection $collection): bool
    {
        $key = self::BURST_KEY.$collection->id;
        $count = (int) Redis::incr($key);

        if ($count === 1) {
            Redis::expire($key, 60);
        }

        return $count <= self::BURST_LIMIT;
    }

    protected static function owner(Collection $collection): ?Profile
    {
        if (! PostCollectionService::enabled() || $collection->uri !== null) {
            return null;
        }

        $owner = $collection->profile;

        return $owner && $owner->domain === null && $owner->status === null ? $owner : null;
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
        if ($inboxes === []) {
            return;
        }

        ActivityPubFanoutService::dispatch($from, $activity, $inboxes);
    }
}
