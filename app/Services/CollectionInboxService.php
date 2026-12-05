<?php

namespace App\Services;

use App\Jobs\CollectionPipeline\IngestRemoteCollection;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteActorCollections;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteCollection;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\CollectionItemRemoval;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\RemoteCollectionActor;
use App\Models\Status;
use App\Util\ActivityPub\Helpers;

class CollectionInboxService
{
    public static function isCollection(mixed $object): bool
    {
        if (! is_array($object)) {
            return false;
        }

        $types = is_array($object['type'] ?? null) ? $object['type'] : [$object['type'] ?? null];

        return in_array(RemoteCollectionService::TYPE, $types, true);
    }

    public static function upsert(array $payload): void
    {
        $actor = self::actor($payload);
        $object = $payload['object'] ?? null;
        $id = is_array($object) ? ($object['id'] ?? null) : null;
        $owner = is_array($object) ? self::idOf($object['attributedTo'] ?? null) : null;

        if (! $actor || ! is_string($id) || ! is_string($owner) || $owner !== $actor->remote_url || ! RemoteCollectionService::acceptableUrl($id) || ! self::sameHost($id, $actor->remote_url)) {
            return;
        }

        $existing = Collection::query()->where('uri', $id)->first();

        if ($existing) {
            if ((int) $existing->profile_id === (int) $actor->id) {
                $existing->remote_updated = null;
                $existing->timestamps = false;
                $existing->save();
                RefreshRemoteCollection::dispatch((int) $existing->id);
            }

            return;
        }

        if (self::followedHere($actor)) {
            IngestRemoteCollection::dispatch($id);
        }
    }

    public static function delete(string $actorUrl, string $id): bool
    {
        $collection = Collection::query()->where('uri', $id)->first();

        if (! $collection) {
            return false;
        }

        $owner = $collection->profile;

        if ($owner && $owner->remote_url === $actorUrl) {
            RemoteCollectionService::purge($collection);
        }

        return true;
    }

    public static function isKnown(string $id): bool
    {
        return Collection::query()->where('uri', $id)->exists();
    }

    public static function add(array $payload): void
    {
        [$actor, $target, $object] = self::parts($payload);

        if (! $actor) {
            return;
        }

        if (self::pinTarget($actor, $target)) {
            return;
        }

        if (! self::sameHost($target, $actor->remote_url)) {
            return;
        }

        $status = Helpers::findExistingStatus($object);
        $localPost = $status && $status->uri === null;
        $collection = Collection::query()->where('uri', $target)->first();

        if ($collection && (int) $collection->profile_id !== (int) $actor->id) {
            return;
        }

        if (! $collection) {
            if (! $localPost && ! self::followedHere($actor)) {
                return;
            }

            $collection = RemoteCollectionService::sync($target, null, true)['collection'];

            if (! $collection || (int) $collection->profile_id !== (int) $actor->id) {
                return;
            }
        }

        $item = RemoteCollectionService::addItem($collection, $object);

        if ($localPost) {
            self::collected($collection, $status, $actor, $item);
        }
    }

    public static function remove(array $payload): void
    {
        [$actor, $target, $object] = self::parts($payload);

        if (! $actor || self::pinTarget($actor, $target)) {
            return;
        }

        $collection = Collection::query()->where('uri', $target)->first();

        if ($collection) {
            if ((int) $collection->profile_id === (int) $actor->id) {
                RemoteCollectionService::removeItem($collection, $object);
            }

            return;
        }

        $local = self::localCollection($target);
        $status = $local ? Helpers::findExistingStatus($object) : null;

        if ($local && $status && (int) $status->profile_id === (int) $actor->id) {
            CollectionService::removeByAuthor($local, $status);
        }
    }

    protected static function collected(Collection $collection, Status $status, Profile $collector, ?CollectionItem $item): void
    {
        $authorId = (int) $status->profile_id;
        $removed = CollectionItemRemoval::query()->where('collection_id', $collection->id)->where('status_id', $status->id)->exists();
        $refused = CollectionService::collectError($status, $collector) !== null || CollectionService::blocksDomain($authorId, $collector->domain);

        if ($removed) {
            CollectionFederationService::authorRemove($collection, $status);

            return;
        }

        if ($refused) {
            CollectionService::removeByAuthor($collection, $status);

            return;
        }

        if ($item) {
            CollectionNotificationService::notify($item, $status, $collector);
        }
    }

    protected static function pinTarget(Profile $actor, string $target): bool
    {
        $links = RemoteCollectionActor::query()->where('profile_id', $actor->id)->first();

        if (! $links || $links->pinned_url === null || $links->pinned_url !== $target) {
            return false;
        }

        $links->pinned_synced_at = null;
        $links->save();
        RefreshRemoteActorCollections::dispatch((int) $actor->id, 'pinned');

        return true;
    }

    protected static function localCollection(string $url): ?Collection
    {
        $local = Helpers::validateLocalUrl($url);
        $path = is_string($local) ? parse_url($local, PHP_URL_PATH) : null;

        if (! is_string($path) || ! preg_match('#^/c/(\d+)/?$#', $path, $match)) {
            return null;
        }

        return Collection::query()->whereNull('uri')->find($match[1]);
    }

    /**
     * @return array{0: Profile|null, 1: string, 2: string}
     */
    protected static function parts(array $payload): array
    {
        $actor = self::actor($payload);
        $target = self::idOf($payload['target'] ?? null);
        $object = self::idOf($payload['object'] ?? null);

        if (! is_string($target) || ! is_string($object) || $target === '' || $object === '' || strlen($target) > 500 || strlen($object) > 500) {
            return [null, '', ''];
        }

        return [$actor, $target, $object];
    }

    protected static function idOf(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (! is_array($value)) {
            return null;
        }

        if (isset($value['id'])) {
            return is_string($value['id']) ? $value['id'] : null;
        }

        return array_is_list($value) && $value !== [] ? self::idOf($value[0]) : null;
    }

    protected static function actor(array $payload): ?Profile
    {
        $url = self::idOf($payload['actor'] ?? null);

        if (! is_string($url) || ! Helpers::validateUrl($url)) {
            return null;
        }

        $actor = Helpers::profileFetch($url);

        return $actor && $actor->domain !== null && $actor->status === null ? $actor : null;
    }

    protected static function followedHere(Profile $actor): bool
    {
        return Follower::query()->where('following_id', $actor->id)->exists();
    }

    protected static function sameHost(string $url, mixed $other): bool
    {
        $a = parse_url($url, PHP_URL_HOST);
        $b = is_string($other) ? parse_url($other, PHP_URL_HOST) : null;

        return is_string($a) && is_string($b) && strcasecmp($a, $b) === 0;
    }
}
