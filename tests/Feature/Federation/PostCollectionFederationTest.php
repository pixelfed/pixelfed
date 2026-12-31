<?php

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\PostCollectionService;
use App\Services\ProfileDisplayService;
use App\Services\StarterKitFederationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
    ]);
});

function pcfHeaders(): array
{
    return ['Accept' => 'application/activity+json'];
}

function pcfUser(array $profile = []): User
{
    $user = User::factory()->create();
    $user->refresh();

    if ($profile) {
        $user->profile->update($profile);
        $user->refresh();
        AccountService::del($user->profile_id);
    }

    return $user;
}

function pcfRemote(string $username, array $attrs = []): Profile
{
    $url = "https://remote.example/users/{$username}";

    return Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'username' => "@{$username}@remote.example",
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'sharedInbox' => 'https://remote.example/inbox',
        'followers_url' => $url.'/followers',
        'last_fetched_at' => now(),
        ...$attrs,
    ]);
}

function pcfPost(User|Profile $author, array $attrs = []): Status
{
    $profile = $author instanceof User ? $author->profile : $author;
    $remote = $profile->domain !== null;

    $status = Status::factory()->create([
        'profile_id' => $profile->id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        ...($remote ? ['local' => false, 'uri' => $profile->remote_url.'/statuses/'.uniqid()] : []),
        ...$attrs,
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $profile->id,
        ...($author instanceof User ? ['user_id' => $author->id] : []),
        ...($remote
            ? ['remote_media' => true, 'remote_url' => 'https://remote.example/media/'.$status->id.'.jpg', 'media_path' => 'https://remote.example/media/'.$status->id.'.jpg']
            : ['media_path' => 'public/m/_v2/'.$profile->id.'/'.$status->id.'.jpg']),
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

/**
 * @param  list<Status>  $posts
 */
function pcfCollection(User $user, array $attrs = [], array $posts = []): Collection
{
    $collection = new Collection;
    $collection->profile_id = $user->profile_id;
    $collection->title = $attrs['title'] ?? 'Ring road';
    $collection->description = $attrs['description'] ?? null;
    $collection->visibility = $attrs['visibility'] ?? 'public';
    $collection->sort = $attrs['sort'] ?? 'oldest';
    $collection->is_nsfw = $attrs['is_nsfw'] ?? false;
    $collection->published_at = array_key_exists('published_at', $attrs) ? $attrs['published_at'] : now();
    $collection->save();

    foreach ($posts as $i => $status) {
        CollectionItem::create([
            'collection_id' => $collection->id,
            'object_type' => Status::class,
            'object_id' => $status->id,
            'order' => $i,
        ]);
    }

    return $collection->fresh();
}

describe('collection object', function () {
    it('serves a public collection as a PostCollection', function () {
        $user = pcfUser();
        $posts = [pcfPost($user), pcfPost($user), pcfPost($user)];
        $collection = pcfCollection($user, ['description' => "Ten days\naround Iceland"], $posts);

        $res = $this->get('/c/'.$collection->id, pcfHeaders())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->assertHeader('Vary', 'Accept');

        $json = $res->json();

        expect($json['type'])->toBe('PostCollection')
            ->and($json['@context'][0])->toBe('https://www.w3.org/ns/activitystreams')
            ->and($json['@context'][1]['pixelfed'])->toBe('http://pixelfed.org/ns#')
            ->and($json['@context'][1]['PostCollection'])->toBe('pixelfed:PostCollection')
            ->and($json['id'])->toBe(url('/c/'.$collection->id))
            ->and($json['url'])->toBe(url('/c/'.$collection->id))
            ->and($json['attributedTo'])->toBe($user->profile->permalink())
            ->and($json['name'])->toBe('Ring road')
            ->and($json['summary'])->toBe('<p>Ten days<br>around Iceland</p>')
            ->and($json['sensitive'])->toBeFalse()
            ->and($json['image']['type'])->toBe('Image')
            ->and($json['image']['mediaType'])->toBe('image/jpeg')
            ->and($json['totalItems'])->toBe(3)
            ->and($json['orderedItems'])->toBe(array_map(fn (Status $s) => $s->url(), $posts))
            ->and($json)->not->toHaveKey('first');
    });

    it('lists items in the order the owner picked', function () {
        $user = pcfUser();
        $posts = [pcfPost($user), pcfPost($user), pcfPost($user)];
        $collection = pcfCollection($user, ['sort' => 'recent'], $posts);

        $items = $this->get('/c/'.$collection->id, pcfHeaders())->json('orderedItems');

        expect($items)->toBe(array_reverse(array_map(fn (Status $s) => $s->url(), $posts)));
    });

    it('pages long collections', function () {
        $user = pcfUser();
        $posts = array_map(fn () => pcfPost($user), range(1, 25));
        $collection = pcfCollection($user, [], $posts);
        $id = url('/c/'.$collection->id);
        $uris = array_map(fn (Status $s) => $s->url(), $posts);

        $json = $this->get('/c/'.$collection->id, pcfHeaders())->assertOk()->json();

        expect($json['totalItems'])->toBe(25)
            ->and($json['first'])->toBe($id.'?page=1')
            ->and($json['last'])->toBe($id.'?page=2')
            ->and($json)->not->toHaveKey('orderedItems');

        $first = $this->get('/c/'.$collection->id.'?page=1', pcfHeaders())->assertOk()->json();

        expect($first['type'])->toBe('OrderedCollectionPage')
            ->and($first['id'])->toBe($id.'?page=1')
            ->and($first['partOf'])->toBe($id)
            ->and($first['next'])->toBe($id.'?page=2')
            ->and($first)->not->toHaveKey('prev')
            ->and($first['orderedItems'])->toBe(array_slice($uris, 0, PostCollectionService::PAGE_SIZE));

        $second = $this->get('/c/'.$collection->id.'?page=2', pcfHeaders())->assertOk()->json();

        expect($second['prev'])->toBe($id.'?page=1')
            ->and($second)->not->toHaveKey('next')
            ->and($second['orderedItems'])->toBe(array_slice($uris, PostCollectionService::PAGE_SIZE));

        $this->get('/c/'.$collection->id.'?page=3', pcfHeaders())->assertNotFound();
        $this->get('/c/'.$collection->id.'?page=0', pcfHeaders())->assertNotFound();
        $this->get('/c/'.$collection->id.'?page=abc', pcfHeaders())->assertNotFound();
    });

    it('leaves out posts that are not public or whose author does not allow it', function () {
        $user = pcfUser();
        $alice = pcfRemote('alice');
        $bob = pcfRemote('bob', ['can_collect' => 'nobody']);

        $mine = pcfPost($user);
        $followersOnly = pcfPost($user, ['scope' => 'private', 'visibility' => 'private']);
        $allowed = pcfPost($alice);
        $refused = pcfPost($bob);

        $collection = pcfCollection($user, [], [$mine, $followersOnly, $allowed, $refused]);

        $json = $this->get('/c/'.$collection->id, pcfHeaders())->json();

        expect($json['totalItems'])->toBe(2)
            ->and($json['orderedItems'])->toBe([$mine->url(), $allowed->uri]);
    });

    it('marks a sensitive collection', function () {
        $user = pcfUser();
        $collection = pcfCollection($user, ['is_nsfw' => true], [pcfPost($user)]);

        expect($this->get('/c/'.$collection->id, pcfHeaders())->json('sensitive'))->toBeTrue();
    });

    it('does not serve collections that are not public', function (array $attrs, array $profile) {
        $user = pcfUser($profile);
        $collection = pcfCollection($user, $attrs, [pcfPost($user)]);

        $this->get('/c/'.$collection->id, pcfHeaders())->assertNotFound();
    })->with([
        'private' => [['visibility' => 'private'], []],
        'draft' => [['visibility' => 'draft', 'published_at' => null], []],
        'unpublished' => [['published_at' => null], []],
        'locked owner' => [[], ['is_private' => true]],
        'suspended owner' => [[], ['status' => 'suspended']],
    ]);

    it('answers unknown collections with 404', function () {
        $this->get('/c/999999999', pcfHeaders())->assertNotFound();
        $this->get('/c/nope', pcfHeaders())->assertNotFound();
    });
});

describe('web page', function () {
    it('links the page to its ActivityPub object', function () {
        $user = pcfUser();
        $collection = pcfCollection($user, [], [pcfPost($user)]);

        $this->get('/c/'.$collection->id)
            ->assertOk()
            ->assertViewIs('webui')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('<link rel="alternate" type="application/activity+json" href="'.url('/c/'.$collection->id).'">', false);
    });

    it('does not link private collections', function () {
        $user = pcfUser();
        $collection = pcfCollection($user, ['visibility' => 'private'], [pcfPost($user)]);

        $this->actingAs($user)
            ->get('/c/'.$collection->id)
            ->assertOk()
            ->assertDontSee('application/activity+json', false);
    });

    it('keeps serving the page when federation is off', function () {
        config(['federation.activitypub.enabled' => false]);
        $user = pcfUser();
        $collection = pcfCollection($user, [], [pcfPost($user)]);

        $this->get('/c/'.$collection->id)
            ->assertOk()
            ->assertViewIs('webui')
            ->assertDontSee('application/activity+json', false);
    });
});

describe('actor', function () {
    it('advertises postCollections and pinnedCollections', function () {
        $user = pcfUser();

        $actor = $this->get('/users/'.$user->profile->username, pcfHeaders())->assertOk()->json();

        expect($actor['postCollections'])->toBe($user->profile->permalink('/collections'))
            ->and($actor['pinnedCollections'])->toBe($user->profile->permalink('/collections/pinned'))
            ->and($actor['@context'][2]['postCollections'])->toBe(['@id' => 'pixelfed:postCollections', '@type' => '@id'])
            ->and($actor['@context'][2]['pinnedCollections'])->toBe(['@id' => 'pixelfed:pinnedCollections', '@type' => '@id'])
            ->and($actor['@context'][2]['canCollect'])->toBe(['@id' => 'pixelfed:canCollect', '@type' => '@id'])
            ->and($actor['featuredCollections'])->toBe(StarterKitFederationService::collectionsUrl($user->profile));
    });

    it('lists public collections newest first', function () {
        $user = pcfUser();
        $old = pcfCollection($user, ['published_at' => now()->subDays(2)], [pcfPost($user)]);
        $new = pcfCollection($user, ['published_at' => now()->subDay()], [pcfPost($user)]);
        pcfCollection($user, ['visibility' => 'private'], [pcfPost($user)]);
        pcfCollection($user, ['visibility' => 'draft', 'published_at' => null], [pcfPost($user)]);

        $json = $this->get('/users/'.$user->profile->username.'/collections', pcfHeaders())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->json();

        expect($json['type'])->toBe('OrderedCollection')
            ->and($json['id'])->toBe($user->profile->permalink('/collections'))
            ->and($json['totalItems'])->toBe(2)
            ->and($json['orderedItems'])->toBe([url('/c/'.$new->id), url('/c/'.$old->id)]);
    });

    it('pages a long list of collections', function () {
        $user = pcfUser();

        foreach (range(1, 21) as $i) {
            pcfCollection($user, ['published_at' => now()->subMinutes($i)]);
        }

        $json = $this->get('/users/'.$user->profile->username.'/collections', pcfHeaders())->json();
        $page = $this->get('/users/'.$user->profile->username.'/collections?page=2', pcfHeaders())->assertOk()->json();

        expect($json['totalItems'])->toBe(21)
            ->and($json['first'])->toBe($user->profile->permalink('/collections').'?page=1')
            ->and($page['orderedItems'])->toHaveCount(1);
    });

    it('lists pinned collections in order and skips ones that are no longer public', function () {
        $user = pcfUser();
        $first = pcfCollection($user, ['title' => 'Ring road'], [pcfPost($user)]);
        $second = pcfCollection($user, ['title' => 'Film scans'], [pcfPost($user)]);
        $hidden = pcfCollection($user, ['visibility' => 'private'], [pcfPost($user)]);

        ProfileDisplayService::save(UserSetting::firstOrCreate(['user_id' => $user->id]), $user->profile_id, [
            'pinned_collections' => [(string) $second->id, (string) $hidden->id, (string) $first->id],
        ]);

        $json = $this->get('/users/'.$user->profile->username.'/collections/pinned', pcfHeaders())->assertOk()->json();

        expect($json['type'])->toBe('OrderedCollection')
            ->and($json['id'])->toBe($user->profile->permalink('/collections/pinned'))
            ->and($json['totalItems'])->toBe(2)
            ->and($json['orderedItems'])->toBe([url('/c/'.$second->id), url('/c/'.$first->id)]);
    });

    it('lists nothing for a locked account', function () {
        $user = pcfUser(['is_private' => true]);
        pcfCollection($user, [], [pcfPost($user)]);

        $json = $this->get('/users/'.$user->profile->username.'/collections', pcfHeaders())->assertOk()->json();

        expect($json['totalItems'])->toBe(0)
            ->and($json['orderedItems'])->toBe([]);
    });

    it('sends browsers to the profile', function () {
        $user = pcfUser();

        $this->get('/users/'.$user->profile->username.'/collections')->assertRedirect('/'.$user->profile->username);
        $this->get('/users/'.$user->profile->username.'/collections/pinned')->assertRedirect('/'.$user->profile->username);
    });

    it('hides the lists when federation is off', function () {
        config(['federation.activitypub.enabled' => false]);
        $user = pcfUser();

        $this->get('/users/'.$user->profile->username.'/collections', pcfHeaders())->assertNotFound();
        $this->get('/users/'.$user->profile->username.'/collections/pinned', pcfHeaders())->assertNotFound();
    });
});
