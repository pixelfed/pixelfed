<?php

use App\Jobs\CollectionPipeline\DeliverCollectionUpdate;
use App\Jobs\CollectionPipeline\IngestRemoteCollection;
use App\Jobs\Federation\DeliverActivityChunk;
use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteActorCollections;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteCollection;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\CollectionItemRemoval;
use App\Models\Follower;
use App\Models\InstanceActor;
use App\Models\Media;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\RemoteCollectionActor;
use App\Models\RemoteCollectionItem;
use App\Models\Status;
use App\Models\User;
use App\Models\UserDomainBlock;
use App\Models\UserSetting;
use App\Services\CollectionFederationService;
use App\Services\CollectionInboxService;
use App\Services\CollectionNotificationService;
use App\Services\CollectionService;
use App\Services\PostCollectionService;
use App\Services\ProfileDisplayService;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
    ]);

    foreach (['remote.example', 'elsewhere.example'] as $host) {
        Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', $host), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    }

    Cache::put('instances:banned:domains', [], 1209600);
});

function caUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function caRemote(string $username, string $host = 'remote.example', array $attrs = []): Profile
{
    $url = "https://{$host}/users/{$username}";

    return Profile::factory()->remote()->create([
        'domain' => $host,
        'username' => "@{$username}@{$host}",
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'sharedInbox' => "https://{$host}/inbox",
        'followers_url' => $url.'/followers',
        'is_private' => false,
        'last_fetched_at' => now(),
        ...$attrs,
    ]);
}

function caPost(User|Profile $author): Status
{
    $profile = $author instanceof User ? $author->profile : $author;
    $remote = $profile->domain !== null;

    $status = Status::factory()->create([
        'profile_id' => $profile->id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        ...($remote ? ['local' => false, 'uri' => $profile->remote_url.'/statuses/'.uniqid()] : []),
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $profile->id,
        ...($author instanceof User ? ['user_id' => $author->id] : []),
        'media_path' => $remote ? 'https://'.$profile->domain.'/m/'.$status->id.'.jpg' : 'public/m/_v2/'.$profile->id.'/'.$status->id.'.jpg',
        ...($remote ? ['remote_media' => true, 'remote_url' => 'https://'.$profile->domain.'/m/'.$status->id.'.jpg'] : []),
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function caCollection(User $user, array $attrs = []): Collection
{
    $collection = new Collection;
    $collection->profile_id = $user->profile_id;
    $collection->title = $attrs['title'] ?? 'Ring road';
    $collection->visibility = $attrs['visibility'] ?? 'public';
    $collection->sort = 'oldest';
    $collection->published_at = array_key_exists('published_at', $attrs) ? $attrs['published_at'] : now();
    $collection->save();

    return $collection->fresh();
}

function caRemoteCollection(Profile $owner, array $statuses = [], string $uri = 'https://remote.example/c/77'): Collection
{
    $collection = new Collection;
    $collection->profile_id = $owner->id;
    $collection->uri = $uri;
    $collection->title = 'Coastal winter';
    $collection->visibility = 'public';
    $collection->sort = 'oldest';
    $collection->published_at = now()->subDay();
    $collection->total_items = count($statuses);
    $collection->last_fetched_at = now();
    $collection->save();

    foreach (array_values($statuses) as $i => $status) {
        $uri = $status->url();
        RemoteCollectionItem::query()->create(['collection_id' => $collection->id, 'position' => $i, 'uri' => $uri, 'uri_hash' => hash('sha256', $uri), 'status_id' => $status->id]);
        CollectionItem::create(['collection_id' => $collection->id, 'object_type' => Status::class, 'object_id' => $status->id, 'order' => $i]);
    }

    return $collection->fresh();
}

function caFollower(User $user): Profile
{
    $follower = caRemote('fan');
    Follower::create(['profile_id' => $follower->id, 'following_id' => $user->profile_id]);

    return $follower;
}

function caSent(string $type, ?Closure $check = null): array
{
    $found = [];

    Queue::assertPushed(DeliverActivityChunk::class, function ($job) use ($type, $check, &$found) {
        if (($job->activity()['type'] ?? null) === $type && (! $check || $check($job->activity(), $job->inboxes()))) {
            $found[] = ['activity' => $job->activity(), 'inboxes' => $job->inboxes()];
        }

        return true;
    });

    return $found;
}

function caSeed(): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    Cache::forever(InstanceActor::PKI_PRIVATE, $private);
}

describe('sending', function () {
    it('sends Create to followers when a public collection is made', function () {
        $user = caUser();
        caFollower($user);
        Passport::actingAs($user, ['read', 'write']);

        $id = $this->postJson('/api/v1.2/collections', ['title' => 'Ring road'])->assertCreated()->json('id');

        $sent = caSent('Create');

        expect($sent)->toHaveCount(1)
            ->and($sent[0]['inboxes'])->toBe(['https://remote.example/inbox'])
            ->and($sent[0]['activity']['object']['type'])->toBe('PostCollection')
            ->and($sent[0]['activity']['object']['id'])->toBe(PostCollectionService::id($id))
            ->and($sent[0]['activity']['object'])->not->toHaveKey('orderedItems');
    });

    it('sends nothing for private collections and drafts', function () {
        $user = caUser();
        caFollower($user);
        Passport::actingAs($user, ['read', 'write']);

        $this->postJson('/api/v1.2/collections', ['title' => 'Mine', 'visibility' => 'private'])->assertCreated();
        $this->postJson('/api/v1.2/collections', ['title' => 'Later', 'visibility' => 'draft'])->assertCreated();

        Queue::assertNotPushed(DeliverActivityChunk::class);
    });

    it('sends Add to followers and the post author', function () {
        $user = caUser();
        caFollower($user);
        $author = caRemote('ana', 'elsewhere.example');
        $post = caPost($author);
        $collection = caCollection($user);

        CollectionService::addStatus($collection, $post, $user->profile);

        $sent = caSent('Add');

        expect($sent)->toHaveCount(1)
            ->and($sent[0]['inboxes'])->toEqualCanonicalizing(['https://remote.example/inbox', 'https://elsewhere.example/inbox'])
            ->and($sent[0]['activity']['object'])->toBe($post->uri)
            ->and($sent[0]['activity']['target'])->toBe(PostCollectionService::id($collection))
            ->and($sent[0]['activity']['cc'])->toContain($author->remote_url);
    });

    it('sends one Update instead of many Adds to followers in a burst', function () {
        $user = caUser();
        caFollower($user);
        $collection = caCollection($user);

        foreach (range(1, CollectionFederationService::BURST_LIMIT + 1) as $i) {
            CollectionService::addStatus($collection, caPost($user), $user->profile);
        }

        expect(caSent('Add'))->toHaveCount(CollectionFederationService::BURST_LIMIT);
        Queue::assertPushed(DeliverCollectionUpdate::class);
    });

    it('sends Remove when a post leaves a collection', function () {
        $user = caUser();
        caFollower($user);
        $post = caPost($user);
        $collection = caCollection($user);
        CollectionService::addStatus($collection, $post, $user->profile);

        CollectionService::removeStatus($collection, (int) $post->id);

        expect(caSent('Remove', fn ($a) => $a['object'] === $post->url()))->toHaveCount(1);
    });

    it('sends Delete when a collection is hidden or deleted, and Create when it comes back', function () {
        $user = caUser();
        caFollower($user);
        $collection = caCollection($user);
        Passport::actingAs($user, ['read', 'write']);

        $this->putJson('/api/v1.2/collections/'.$collection->id, ['visibility' => 'private'])->assertOk();
        $this->putJson('/api/v1.2/collections/'.$collection->id, ['visibility' => 'public'])->assertOk();
        $this->deleteJson('/api/v1.2/collections/'.$collection->id)->assertOk();

        $deletes = caSent('Delete');

        expect($deletes)->toHaveCount(2)
            ->and($deletes[0]['activity']['object'])->toBe(['id' => PostCollectionService::id($collection), 'type' => 'Tombstone'])
            ->and(caSent('Create'))->toHaveCount(1);
    });

    it('queues one Update for edits and delivers the latest copy', function () {
        $user = caUser();
        caFollower($user);
        $collection = caCollection($user);
        Passport::actingAs($user, ['read', 'write']);

        $this->putJson('/api/v1.2/collections/'.$collection->id, ['title' => 'Ring road, day two'])->assertOk();

        Queue::assertPushed(DeliverCollectionUpdate::class, fn ($job) => $job->collectionId === (int) $collection->id && $job->delay !== null);

        CollectionFederationService::deliverUpdate($collection->fresh());

        expect(caSent('Update', fn ($a) => $a['object']['name'] === 'Ring road, day two'))->toHaveCount(1);
    });

    it('sends pin changes and reorders', function () {
        $user = caUser();
        caFollower($user);
        $first = caCollection($user);
        $second = caCollection($user, ['title' => 'Film scans']);
        $settings = UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        ProfileDisplayService::save($settings, $user->profile_id, ['pinned_collections' => [(string) $first->id, (string) $second->id]]);
        ProfileDisplayService::save($settings->fresh(), $user->profile_id, ['pinned_collections' => [(string) $second->id, (string) $first->id]]);
        ProfileDisplayService::save($settings->fresh(), $user->profile_id, ['pinned_collections' => [(string) $second->id]]);

        $target = $user->profile->permalink('/collections/pinned');

        expect(caSent('Add', fn ($a) => $a['target'] === $target))->toHaveCount(2)
            ->and(caSent('Remove', fn ($a) => $a['target'] === $target && $a['object'] === PostCollectionService::id($first)))->toHaveCount(1);
        Queue::assertPushed(FederateActorUpdate::class);
    });
});

describe('receiving', function () {
    it('appends posts the owner adds and links ones we have', function () {
        $owner = caRemote('tove');
        $known = caPost($owner);
        $collection = caRemoteCollection($owner);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $known->uri, 'target' => $collection->uri]);

        expect(CollectionItem::query()->where('collection_id', $collection->id)->pluck('object_id')->all())->toBe([$known->id])
            ->and($collection->fresh()->total_items)->toBe(1);
    });

    it('ignores Adds from anyone but the owner', function () {
        $owner = caRemote('tove');
        $other = caRemote('mallory');
        $collection = caRemoteCollection($owner);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $other->remote_url, 'object' => caPost($other)->uri, 'target' => $collection->uri]);

        expect(RemoteCollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0);
    });

    it('stores the collection and tells a local author their post was collected', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        caSeed();
        Http::fake(['https://remote.example/c/77' => Http::response(json_encode([
            'id' => 'https://remote.example/c/77', 'type' => 'PostCollection', 'attributedTo' => $owner->remote_url,
            'name' => 'Coastal winter', 'totalItems' => 1, 'orderedItems' => [$post->url()],
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => 'https://remote.example/c/77']);

        $collection = Collection::query()->where('uri', 'https://remote.example/c/77')->first();
        $notification = Notification::query()->where('profile_id', $author->profile_id)->where('action', 'collection')->first();

        expect($collection)->not->toBeNull()
            ->and($notification)->not->toBeNull()
            ->and($notification->actor_id)->toBe($owner->id);

        Passport::actingAs($author, ['read']);

        $res = $this->getJson('/api/v1/notifications?_pe=1')->assertOk();
        $entry = collect($res->json())->firstWhere('type', 'collection');

        expect($entry['collection']['title'])->toBe('Coastal winter')
            ->and($entry['collection']['remote'])->toBeTrue()
            ->and($entry['collection']['domain'])->toBe('remote.example')
            ->and($entry['collection']['sensitive'])->toBeFalse()
            ->and(collect($entry['collection']['previews'])->pluck('status_id')->all())->toBe([(string) $post->id])
            ->and($entry['status']['id'])->toBe((string) $post->id)
            ->and(collect($this->getJson('/api/v1/notifications')->json())->pluck('type')->all())->not->toContain('collection');
    });

    it('sends Remove back when the author does not allow collecting', function () {
        $owner = caRemote('tove');
        $author = caUser();
        UserSetting::query()->updateOrCreate(['user_id' => $author->id], ['can_collect' => 'nobody']);
        CollectionService::forgetCollectPolicy($author->profile_id);
        $post = caPost($author);
        $collection = caRemoteCollection($owner);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => $collection->uri]);

        expect(caSent('Remove', fn ($a, $inboxes) => $a['actor'] === $author->profile->permalink() && $a['target'] === $collection->uri && $inboxes === [$owner->inbox_url]))->toHaveCount(1)
            ->and(CollectionItemRemoval::query()->where('collection_id', $collection->id)->where('status_id', $post->id)->exists())->toBeTrue()
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0)
            ->and(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('sends Remove again when a collection re-adds a removed post', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        $collection = caRemoteCollection($owner);
        CollectionItemRemoval::create(['collection_id' => $collection->id, 'status_id' => $post->id, 'profile_id' => $author->profile_id]);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => $collection->uri]);

        expect(caSent('Remove', fn ($a) => $a['actor'] === $author->profile->permalink()))->toHaveCount(1)
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0)
            ->and(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('drops posts the owner removes, with their notification', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        $collection = caRemoteCollection($owner, [$post]);
        $item = CollectionItem::query()->where('collection_id', $collection->id)->first();
        Notification::create(['profile_id' => $author->profile_id, 'actor_id' => $owner->id, 'action' => 'collection', 'item_id' => $item->id, 'item_type' => CollectionItem::class]);

        CollectionInboxService::remove(['type' => 'Remove', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => $collection->uri]);

        expect(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0)
            ->and(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('lets a remote author take their post out of a local collection', function () {
        $user = caUser();
        caFollower($user);
        $author = caRemote('ana', 'elsewhere.example');
        $post = caPost($author);
        $collection = caCollection($user);
        CollectionItem::create(['collection_id' => $collection->id, 'object_type' => Status::class, 'object_id' => $post->id, 'order' => 0]);

        CollectionInboxService::remove(['type' => 'Remove', 'actor' => $author->remote_url, 'object' => $post->uri, 'target' => PostCollectionService::id($collection)]);

        expect(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0)
            ->and(CollectionItemRemoval::query()->where('collection_id', $collection->id)->where('status_id', $post->id)->exists())->toBeTrue()
            ->and(caSent('Remove', fn ($a) => $a['actor'] === $user->profile->permalink()))->toHaveCount(1);
    });

    it('ignores Removes from someone who is not the author', function () {
        $user = caUser();
        $author = caRemote('ana', 'elsewhere.example');
        $other = caRemote('mallory');
        $post = caPost($author);
        $collection = caCollection($user);
        CollectionItem::create(['collection_id' => $collection->id, 'object_type' => Status::class, 'object_id' => $post->id, 'order' => 0]);

        CollectionInboxService::remove(['type' => 'Remove', 'actor' => $other->remote_url, 'object' => $post->uri, 'target' => PostCollectionService::id($collection)]);

        expect(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(1);
    });

    it('stores new collections only from accounts someone here follows', function () {
        $followed = caRemote('tove');
        $stranger = caRemote('mallory');
        Follower::create(['profile_id' => caUser()->profile_id, 'following_id' => $followed->id]);

        foreach ([$followed, $stranger] as $actor) {
            CollectionInboxService::upsert(['type' => 'Create', 'actor' => $actor->remote_url, 'object' => [
                'id' => 'https://remote.example/c/'.$actor->id, 'type' => 'PostCollection', 'attributedTo' => $actor->remote_url,
            ]]);
        }

        Queue::assertPushed(IngestRemoteCollection::class, 1);
        Queue::assertPushed(IngestRemoteCollection::class, fn ($job) => $job->uri === 'https://remote.example/c/'.$followed->id);
    });

    it('refreshes stored collections on Update', function () {
        $owner = caRemote('tove');
        $collection = caRemoteCollection($owner);

        (new Inbox([], null, ['type' => 'Update', 'actor' => $owner->remote_url, 'object' => [
            'id' => $collection->uri, 'type' => 'PostCollection', 'attributedTo' => $owner->remote_url,
        ]]))->handle();

        Queue::assertPushed(RefreshRemoteCollection::class, fn ($job) => $job->collectionId === (int) $collection->id);
    });

    it('removes collections the owner deletes', function () {
        $owner = caRemote('tove');
        $collection = caRemoteCollection($owner);

        expect(CollectionInboxService::delete($owner->remote_url, $collection->uri))->toBeTrue()
            ->and(Collection::query()->find($collection->id))->toBeNull();
    });

    it('refreshes pins when the owner pins or unpins', function () {
        $owner = caRemote('tove');
        RemoteCollectionActor::query()->create(['profile_id' => $owner->id, 'pinned_url' => $owner->remote_url.'/collections/pinned', 'pinned_synced_at' => now()]);

        (new Inbox([], null, ['type' => 'Add', 'actor' => $owner->remote_url, 'object' => 'https://remote.example/c/77', 'target' => $owner->remote_url.'/collections/pinned']))->handle();

        Queue::assertPushed(RefreshRemoteActorCollections::class, fn ($job) => $job->which === 'pinned');
    });
});

describe('notifications and author controls', function () {
    it('tells a local author when someone here collects their post', function () {
        $author = caUser();
        $collector = caUser();
        $post = caPost($author);

        $collection = caCollection($collector);
        CollectionService::addStatus($collection, $post, $collector->profile);

        expect(Notification::query()->where('profile_id', $author->profile_id)->where('action', 'collection')->where('actor_id', $collector->profile_id)->exists())->toBeTrue();

        Passport::actingAs($author, ['read', 'write']);
        $this->deleteJson('/api/v1.2/statuses/'.$post->id.'/collected_by/'.$collection->id)->assertOk();

        expect(Notification::query()->where('profile_id', $author->profile_id)->where('action', 'collection')->exists())->toBeFalse();
    });

    it('notifies once per collection and post, even if the post is added again', function () {
        $author = caUser();
        $collector = caUser();
        $post = caPost($author);
        $collection = caCollection($collector);

        CollectionService::addStatus($collection, $post, $collector->profile);
        CollectionService::removeStatus($collection, (int) $post->id);
        CollectionService::addStatus($collection, $post, $collector->profile);

        expect(Notification::query()->where('action', 'collection')->count())->toBe(0)
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(1);
    });

    it('caps how many collection notifications one account can cause in an hour', function () {
        $author = caUser();
        $collector = caUser();
        $collection = caCollection($collector);

        foreach (range(1, CollectionNotificationService::HOURLY_LIMIT + 2) as $i) {
            CollectionService::addStatus($collection, caPost($author), $collector->profile);
        }

        expect(Notification::query()->where('action', 'collection')->count())->toBe(CollectionNotificationService::HOURLY_LIMIT);
    });

    it('sends Remove back when another server collects a post that is not public', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        $post->scope = 'private';
        $post->visibility = 'private';
        $post->save();
        $collection = caRemoteCollection($owner);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => $collection->uri]);

        expect(caSent('Remove', fn ($a) => $a['actor'] === $author->profile->permalink()))->toHaveCount(1)
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0)
            ->and(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('sends Remove back to a server the author blocked', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        $collection = caRemoteCollection($owner);
        UserDomainBlock::query()->create(['profile_id' => $author->profile_id, 'domain' => 'remote.example']);

        CollectionInboxService::add(['type' => 'Add', 'actor' => $owner->remote_url, 'object' => $post->url(), 'target' => $collection->uri]);

        expect(caSent('Remove', fn ($a) => $a['actor'] === $author->profile->permalink()))->toHaveCount(1)
            ->and(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('respects the notification setting', function () {
        $author = caUser();
        $collector = caUser();

        Passport::actingAs($author, ['read', 'write']);
        $this->getJson('/api/v1.2/settings/notifications')->assertOk()->assertJsonPath('notify_collections', true);
        $this->putJson('/api/v1.2/settings/notifications', ['notify_collections' => false])->assertOk()->assertJsonPath('notify_collections', false);

        CollectionService::addStatus(caCollection($collector), caPost($author), $collector->profile);

        expect(Notification::query()->where('action', 'collection')->count())->toBe(0);
    });

    it('sends Remove to the owner when a local author leaves a remote collection', function () {
        $owner = caRemote('tove');
        $author = caUser();
        $post = caPost($author);
        $collection = caRemoteCollection($owner, [$post]);

        Passport::actingAs($author, ['read', 'write']);

        $this->deleteJson('/api/v1.2/statuses/'.$post->id.'/collected_by/'.$collection->id)->assertOk();

        expect(caSent('Remove', fn ($a, $inboxes) => $a['object'] === $post->url() && $a['target'] === $collection->uri && $inboxes === [$owner->inbox_url]))->toHaveCount(1)
            ->and(CollectionItemRemoval::query()->where('collection_id', $collection->id)->where('status_id', $post->id)->exists())->toBeTrue();
    });
});
