<?php

use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteActorCollections;
use App\Jobs\RemoteCollectionPipeline\RefreshRemoteCollection;
use App\Jobs\RemoteCollectionPipeline\ResolveRemoteCollectionItems;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\InstanceActor;
use App\Models\Media;
use App\Models\Profile;
use App\Models\RemoteCollectionActor;
use App\Models\RemoteCollectionItem;
use App\Models\Status;
use App\Models\User;
use App\Services\RemoteCollectionService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

const RC_HOST = 'remote.example';
const RC_URL = 'https://remote.example/c/77';

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
    ]);
});

function rcSeed(array $banned = []): void
{
    Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', RC_HOST), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', $banned, 1209600);

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    Cache::forever(InstanceActor::PKI_PRIVATE, $private);
}

function rcUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function rcOwner(array $attrs = []): Profile
{
    $url = 'https://'.RC_HOST.'/users/tove';

    return Profile::factory()->remote()->create([
        'domain' => RC_HOST,
        'username' => '@tove@'.RC_HOST,
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'sharedInbox' => 'https://'.RC_HOST.'/inbox',
        'followers_url' => $url.'/followers',
        'is_private' => false,
        'last_fetched_at' => now(),
        ...$attrs,
    ]);
}

function rcPost(Profile $author, ?string $uri = null): Status
{
    $status = Status::factory()->create([
        'profile_id' => $author->id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        'local' => false,
        'uri' => $uri ?? $author->remote_url.'/statuses/'.uniqid(),
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $author->id,
        'remote_media' => true,
        'remote_url' => 'https://'.RC_HOST.'/media/'.$status->id.'.jpg',
        'media_path' => 'https://'.RC_HOST.'/media/'.$status->id.'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function rcDoc(array $items, array $extra = []): array
{
    return [
        '@context' => ['https://www.w3.org/ns/activitystreams', ['pixelfed' => 'http://pixelfed.org/ns#', 'PostCollection' => 'pixelfed:PostCollection']],
        'id' => RC_URL,
        'type' => 'PostCollection',
        'attributedTo' => 'https://'.RC_HOST.'/users/tove',
        'name' => 'Coastal winter',
        'summary' => '<p>Grey mornings<br>on the shore</p>',
        'url' => RC_URL,
        'sensitive' => false,
        'published' => '2026-11-01T10:00:00Z',
        'updated' => '2026-11-20T10:00:00Z',
        'totalItems' => count($items),
        'orderedItems' => $items,
        ...$extra,
    ];
}

function rcFake(array $routes): void
{
    $fakes = [];

    foreach ($routes as $url => $response) {
        $fakes[$url] = is_array($response)
            ? Http::response(json_encode($response), 200, ['Content-Type' => 'application/activity+json', 'ETag' => '"v2"'])
            : $response;
    }

    Http::fake($fakes + ['*' => Http::response('', 404)]);
}

function rcStored(Profile $owner, array $statuses, array $attrs = []): Collection
{
    $collection = new Collection;
    $collection->profile_id = $owner->id;
    $collection->uri = $attrs['uri'] ?? RC_URL;
    $collection->title = $attrs['title'] ?? 'Coastal winter';
    $collection->visibility = 'public';
    $collection->sort = 'oldest';
    $collection->published_at = now()->subDays(10);
    $collection->total_items = count($statuses);
    $collection->remote_updated = $attrs['remote_updated'] ?? '2026-11-20T10:00:00Z';
    $collection->remote_etag = $attrs['remote_etag'] ?? null;
    $collection->last_fetched_at = $attrs['last_fetched_at'] ?? now()->subDays(2);
    $collection->last_viewed_at = $attrs['last_viewed_at'] ?? null;
    $collection->save();

    foreach (array_values($statuses) as $i => $status) {
        RemoteCollectionItem::query()->create([
            'collection_id' => $collection->id,
            'position' => $i,
            'uri' => $status->uri,
            'uri_hash' => hash('sha256', $status->uri),
            'status_id' => $status->id,
        ]);
        CollectionItem::create(['collection_id' => $collection->id, 'object_type' => Status::class, 'object_id' => $status->id, 'order' => $i]);
    }

    return $collection->fresh();
}

describe('fetching a pasted link', function () {
    it('stores a remote collection and links posts we already have', function () {
        $owner = rcOwner();
        $known = rcPost($owner);
        rcSeed();
        rcFake([RC_URL => rcDoc([$known->uri, 'https://'.RC_HOST.'/statuses/unknown'])]);

        Passport::actingAs(rcUser(), ['read']);

        $res = $this->getJson('/api/v1.2/search?resolve=true&q='.urlencode(RC_URL))->assertOk();
        $collection = Collection::query()->where('uri', RC_URL)->first();

        expect($collection)->not->toBeNull()
            ->and($collection->profile_id)->toBe($owner->id)
            ->and($collection->title)->toBe('Coastal winter')
            ->and($collection->description)->toBe("Grey mornings\non the shore")
            ->and($collection->total_items)->toBe(2)
            ->and(RemoteCollectionItem::query()->where('collection_id', $collection->id)->orderBy('position')->pluck('uri')->all())->toBe([$known->uri, 'https://'.RC_HOST.'/statuses/unknown'])
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->pluck('object_id')->all())->toBe([$known->id])
            ->and($res->json('collections.0.remote'))->toBeTrue()
            ->and($res->json('collections.0.domain'))->toBe(RC_HOST)
            ->and($res->json('collections.0.remote_url'))->toBe(RC_URL)
            ->and($res->json('collections.0.total_items'))->toBe(2)
            ->and($res->json('collections.0.sync.state'))->toBe('filling');

        Queue::assertPushed(ResolveRemoteCollectionItems::class);
    });

    it('refuses documents it cannot trust', function (Closure $doc, array $owner) {
        rcOwner($owner);
        rcSeed();
        rcFake([RC_URL => $doc()]);

        Passport::actingAs(rcUser(), ['read']);

        $res = $this->getJson('/api/v1.2/search?resolve=true&q='.urlencode(RC_URL))->assertOk();

        expect($res->json('collections'))->toBe([])
            ->and(Collection::query()->whereNotNull('uri')->count())->toBe(0);
    })->with([
        'not a PostCollection' => [fn () => rcDoc([], ['type' => 'OrderedCollection']), []],
        'owner on another server' => [fn () => rcDoc([], ['attributedTo' => 'https://elsewhere.example/users/tove']), []],
        'id on another server' => [fn () => rcDoc([], ['id' => 'https://elsewhere.example/c/77']), []],
        'locked owner' => [fn () => rcDoc([]), ['is_private' => true]],
    ]);

    it('ignores links to banned servers', function () {
        rcOwner();
        rcSeed([RC_HOST]);
        rcFake([RC_URL => rcDoc([])]);
        $user = rcUser();

        expect(RemoteCollectionService::resolveLink(RC_URL, $user))->toBeNull()
            ->and(RemoteCollectionService::sync(RC_URL)['collection'])->toBeNull();
        Http::assertNothingSent();

        Passport::actingAs($user, ['read']);

        expect($this->getJson('/api/v1.2/search?resolve=true&q='.urlencode(RC_URL))->json('collections'))->toBe([])
            ->and(Collection::query()->whereNotNull('uri')->count())->toBe(0);
    });

    it('cleans remote text and only keeps https links', function () {
        rcOwner();
        rcSeed();
        rcFake([RC_URL => rcDoc([], [
            'name' => "<b>Coastal</b>\u{202E} winter\n\x07again",
            'summary' => "<p>Grey\u{2066} mornings</p><p></p><p></p><p>on the shore\x00</p>",
            'url' => 'javascript://'.RC_HOST.'/%0Aalert(document.domain)',
        ])]);

        $collection = RemoteCollectionService::sync(RC_URL)['collection'];

        expect($collection->title)->toBe('Coastal winter again')
            ->and($collection->description)->toBe("Grey mornings\n\non the shore")
            ->and($collection->remote_url)->toBe(RC_URL);
    });

    it('keeps at most 200 posts', function () {
        rcOwner();
        rcSeed();
        $items = array_map(fn ($i) => 'https://'.RC_HOST.'/statuses/'.$i, range(1, 250));
        rcFake([RC_URL => rcDoc($items)]);

        $collection = RemoteCollectionService::sync(RC_URL)['collection'];

        expect(RemoteCollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(RemoteCollectionService::MAX_ITEMS)
            ->and($collection->total_items)->toBe(250);
    });

    it('walks paged collections', function () {
        rcOwner();
        rcSeed();
        rcFake([
            RC_URL.'?page=2' => ['id' => RC_URL.'?page=2', 'type' => 'OrderedCollectionPage', 'partOf' => RC_URL, 'orderedItems' => ['https://'.RC_HOST.'/statuses/3']],
            RC_URL.'?page=1' => ['id' => RC_URL.'?page=1', 'type' => 'OrderedCollectionPage', 'partOf' => RC_URL, 'next' => RC_URL.'?page=2', 'orderedItems' => ['https://'.RC_HOST.'/statuses/1', 'https://'.RC_HOST.'/statuses/2']],
            RC_URL => rcDoc([], ['orderedItems' => null, 'totalItems' => 3, 'first' => RC_URL.'?page=1']),
        ]);

        $collection = RemoteCollectionService::sync(RC_URL)['collection'];

        expect(RemoteCollectionItem::query()->where('collection_id', $collection->id)->orderBy('position')->pluck('uri')->all())
            ->toBe(['https://'.RC_HOST.'/statuses/1', 'https://'.RC_HOST.'/statuses/2', 'https://'.RC_HOST.'/statuses/3']);
    });
});

describe('checking for updates', function () {
    it('sends If-None-Match and treats 304 as unchanged', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)], ['remote_etag' => '"v1"']);
        rcSeed();
        rcFake([RC_URL => Http::response('', 304)]);

        RemoteCollectionService::refresh($collection);

        Http::assertSent(fn (HttpRequest $request) => $request->url() === RC_URL && $request->header('If-None-Match') === ['"v1"']);
        expect(RemoteCollectionService::syncState($collection->fresh())['state'])->toBe('unchanged')
            ->and($collection->fresh()->last_fetched_at->gt(now()->subMinute()))->toBeTrue();
    });

    it('stops after the quick check when the updated time and count match', function () {
        $owner = rcOwner();
        $post = rcPost($owner);
        $collection = rcStored($owner, [$post]);
        rcSeed();
        rcFake([RC_URL => rcDoc([$post->uri])]);

        RemoteCollectionService::refresh($collection);

        expect(RemoteCollectionService::syncState($collection->fresh())['state'])->toBe('unchanged')
            ->and($collection->fresh()->remote_etag)->toBe('"v2"');
    });

    it('notices changes and counts new posts', function () {
        $owner = rcOwner();
        $first = rcPost($owner);
        $gone = rcPost($owner);
        $collection = rcStored($owner, [$first, $gone]);
        $added = [rcPost($owner), rcPost($owner)];
        rcSeed();
        rcFake([RC_URL => rcDoc([$first->uri, $added[0]->uri, $added[1]->uri], ['updated' => '2026-12-01T10:00:00Z'])]);

        Passport::actingAs(rcUser(), ['read']);
        RemoteCollectionService::refresh($collection);

        $sync = $this->getJson('/api/v1.2/collections/'.$collection->id.'/sync')->assertOk();

        expect($sync->json('state'))->toBe('updated')
            ->and($sync->json('new_posts'))->toBe(2)
            ->and($sync->json('post_count'))->toBe(3)
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->orderBy('order')->pluck('object_id')->all())
            ->toBe([$first->id, $added[0]->id, $added[1]->id]);
    });

    it('marks a failed check and keeps the stored copy', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);
        rcSeed();
        rcFake([RC_URL => Http::response('', 410)]);

        RemoteCollectionService::refresh($collection);

        expect(RemoteCollectionService::syncState($collection->fresh())['state'])->toBe('failed')
            ->and($collection->fresh()->fetch_failed_at)->not->toBeNull()
            ->and(CollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(1);
    });

    it('starts a check for stale collections, for logged-in viewers only', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);

        $this->getJson('/api/v1.2/collections/'.$collection->id)->assertOk()->assertJsonPath('sync.state', 'idle');
        Queue::assertNotPushed(RefreshRemoteCollection::class);

        Passport::actingAs(rcUser(), ['read']);

        $this->getJson('/api/v1.2/collections/'.$collection->id)->assertOk()->assertJsonPath('sync.state', 'checking');
        $this->getJson('/api/v1.2/collections/'.$collection->id)->assertOk();

        Queue::assertPushed(RefreshRemoteCollection::class, 1);
    });

    it('leaves fresh and recently failed collections alone', function () {
        $owner = rcOwner();
        $fresh = rcStored($owner, [rcPost($owner)], ['last_fetched_at' => now()->subHour()]);
        $failed = rcStored($owner, [rcPost($owner)], ['uri' => 'https://'.RC_HOST.'/c/78']);
        $failed->fetch_failed_at = now()->subMinutes(5);
        $failed->save();

        Passport::actingAs(rcUser(), ['read']);

        $this->getJson('/api/v1.2/collections/'.$fresh->id)->assertOk();
        $this->getJson('/api/v1.2/collections/'.$failed->id)->assertOk();

        Queue::assertNotPushed(RefreshRemoteCollection::class);
    });

    it('only answers the sync endpoint for remote collections', function () {
        $user = rcUser();
        $local = new Collection;
        $local->profile_id = $user->profile_id;
        $local->title = 'Mine';
        $local->visibility = 'public';
        $local->published_at = now();
        $local->save();

        Passport::actingAs($user, ['read']);

        $this->getJson('/api/v1.2/collections/'.$local->id.'/sync')->assertNotFound();
    });
});

describe('remote profiles', function () {
    it('saves collection links from the actor document', function () {
        $owner = rcOwner();

        RemoteCollectionService::linkActor($owner, [
            'id' => $owner->remote_url,
            'postCollections' => $owner->remote_url.'/collections',
            'pinnedCollections' => 'https://elsewhere.example/pins',
        ]);

        $row = RemoteCollectionActor::query()->where('profile_id', $owner->id)->first();

        expect($row->collections_url)->toBe($owner->remote_url.'/collections')
            ->and($row->pinned_url)->toBeNull();
    });

    it('shows pinned collections and refreshes them when stale', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);
        RemoteCollectionActor::query()->create([
            'profile_id' => $owner->id,
            'pinned_url' => $owner->remote_url.'/collections/pinned',
            'pinned_ids' => [(string) $collection->id],
        ]);

        Passport::actingAs(rcUser(), ['read']);

        $res = $this->getJson('/api/v1.2/profiles/tove@'.RC_HOST)->assertOk();

        expect(collect($res->json('pinned_collections'))->pluck('id')->all())->toBe([(string) $collection->id])
            ->and($res->json('pinned_collections_syncing'))->toBeTrue();

        Queue::assertPushed(RefreshRemoteActorCollections::class, fn ($job) => $job->which === 'pinned');
    });

    it('syncs a pinned list in order', function () {
        $owner = rcOwner();
        $second = 'https://'.RC_HOST.'/c/78';
        RemoteCollectionActor::query()->create(['profile_id' => $owner->id, 'pinned_url' => $owner->remote_url.'/collections/pinned']);
        rcSeed();
        rcFake([
            $owner->remote_url.'/collections/pinned' => ['id' => $owner->remote_url.'/collections/pinned', 'type' => 'OrderedCollection', 'orderedItems' => [$second, RC_URL]],
            $second => rcDoc([], ['id' => $second, 'url' => $second, 'name' => 'Studio']),
            RC_URL => rcDoc([]),
        ]);

        RemoteCollectionService::syncActor($owner, 'pinned');

        $ids = RemoteCollectionActor::query()->where('profile_id', $owner->id)->first()->pinned_ids;

        expect(Collection::query()->whereIn('id', $ids)->get()->sortBy(fn ($c) => array_search((string) $c->id, $ids))->pluck('title')->values()->all())
            ->toBe(['Studio', 'Coastal winter']);
    });

    it('drops stored collections the owner no longer lists', function () {
        $owner = rcOwner();
        $kept = rcStored($owner, [rcPost($owner)]);
        $gone = rcStored($owner, [rcPost($owner)], ['uri' => 'https://'.RC_HOST.'/c/79']);
        RemoteCollectionActor::query()->create(['profile_id' => $owner->id, 'collections_url' => $owner->remote_url.'/collections']);
        rcSeed();
        rcFake([$owner->remote_url.'/collections' => ['id' => $owner->remote_url.'/collections', 'type' => 'OrderedCollection', 'orderedItems' => [RC_URL]]]);

        RemoteCollectionService::syncActor($owner, 'list');

        expect(Collection::query()->find($kept->id))->not->toBeNull()
            ->and(Collection::query()->find($gone->id))->toBeNull();
    });

    it('asks for a refresh when the collections tab of a remote account opens', function () {
        $owner = rcOwner();
        RemoteCollectionActor::query()->create(['profile_id' => $owner->id, 'collections_url' => $owner->remote_url.'/collections']);

        Passport::actingAs(rcUser(), ['read']);

        $this->getJson('/api/v1.2/accounts/'.$owner->id.'/collections')->assertOk()->assertJsonPath('meta.syncing', true);
        Queue::assertPushed(RefreshRemoteActorCollections::class, fn ($job) => $job->which === 'list');
    });
});

describe('viewing and cleanup', function () {
    it('keeps remote collections read-only and never federates them again', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);
        $user = rcUser();

        $this->get('/c/'.$collection->id, ['Accept' => 'application/activity+json'])->assertNotFound();

        Passport::actingAs($user, ['read', 'write']);

        $this->postJson('/api/v1.2/collections/'.$collection->id.'/items', ['status_ids' => [1]])->assertNotFound();
    });

    it('never sends a stored link that is not https', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);
        $collection->remote_url = 'javascript://'.RC_HOST.'/%0Aalert(1)';
        $collection->save();

        $this->getJson('/api/v1.2/collections/'.$collection->id)->assertOk()->assertJsonPath('remote_url', RC_URL);
    });

    it('asks search engines not to index remote collections', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);

        $this->get('/c/'.$collection->id)
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<link rel="canonical" href="'.RC_URL.'">', false);
    });

    it('keeps remote collections out of the legacy endpoints', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);

        Passport::actingAs(rcUser(), ['read']);

        $this->getJson('/api/v1.1/collections/view/'.$collection->id)->assertNotFound();
        $this->getJson('/api/v1.1/collections/items/'.$collection->id)->assertNotFound();
        expect($this->getJson('/api/v1.1/collections/accounts/'.$owner->id)->json())->toBe([]);
    });

    it('only fetches cover posts until someone opens the collection', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, []);

        foreach (range(0, 5) as $i) {
            $uri = 'https://'.RC_HOST.'/statuses/pending-'.$i;
            RemoteCollectionItem::query()->create(['collection_id' => $collection->id, 'position' => $i, 'uri' => $uri, 'uri_hash' => hash('sha256', $uri)]);
        }

        rcSeed();
        rcFake([]);

        RemoteCollectionService::resolveBatch($collection->fresh());

        $attempts = fn () => RemoteCollectionItem::query()->where('collection_id', $collection->id)->orderBy('position')->pluck('attempts')->all();

        expect($attempts())->toBe([1, 1, 1, 1, 0, 0]);

        RemoteCollectionService::markViewed($collection);
        RemoteCollectionService::resolveBatch($collection->fresh());

        expect($attempts())->toBe([2, 2, 2, 2, 1, 1]);
    });

    it('hides collections from banned servers', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);
        Cache::put('instances:banned:domains', [RC_HOST], 1209600);

        $this->getJson('/api/v1.2/collections/'.$collection->id)->assertNotFound();
    });

    it('removes stored collections when the remote account is deleted', function () {
        $owner = rcOwner();
        $collection = rcStored($owner, [rcPost($owner)]);

        (new DeleteRemoteProfilePipeline($owner))->handle();

        expect(Collection::query()->find($collection->id))->toBeNull()
            ->and(RemoteCollectionItem::query()->where('collection_id', $collection->id)->count())->toBe(0);
    });

    it('prunes collections nobody opened and ones whose server was banned', function () {
        $owner = rcOwner();
        $old = rcStored($owner, [rcPost($owner)], ['last_viewed_at' => now()->subDays(120)]);
        $recent = rcStored($owner, [rcPost($owner)], ['uri' => 'https://'.RC_HOST.'/c/78', 'last_viewed_at' => now()->subDays(3)]);

        $this->artisan('app:collections-prune-remote')->assertSuccessful();

        expect(Collection::query()->find($old->id))->toBeNull()
            ->and(Collection::query()->find($recent->id))->not->toBeNull();

        Cache::put('instances:banned:domains', [RC_HOST], 1209600);
        $this->artisan('app:collections-prune-remote')->assertSuccessful();

        expect(Collection::query()->find($recent->id))->toBeNull();
    });
});

describe('our own collection documents', function () {
    it('send an ETag and answer If-None-Match with 304', function () {
        $user = rcUser();
        $collection = new Collection;
        $collection->profile_id = $user->profile_id;
        $collection->title = 'Ring road';
        $collection->visibility = 'public';
        $collection->sort = 'oldest';
        $collection->published_at = now();
        $collection->save();

        $res = $this->get('/c/'.$collection->id, ['Accept' => 'application/activity+json'])->assertOk();
        $etag = $res->headers->get('ETag');

        expect($etag)->toStartWith('"');

        $this->get('/c/'.$collection->id, ['Accept' => 'application/activity+json', 'If-None-Match' => $etag])
            ->assertStatus(304);
        $this->get('/c/'.$collection->id, ['Accept' => 'application/activity+json', 'If-None-Match' => '"other"'])
            ->assertOk();
    });
});
