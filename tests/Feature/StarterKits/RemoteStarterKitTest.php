<?php

use App\Jobs\RemoteStarterKitPipeline\RefreshRemoteStarterKit;
use App\Models\FeatureAuthorization;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\RemoteStarterKitItem;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Services\FeaturedCollectionService;
use App\Services\RemoteStarterKitService;
use App\Services\SnowflakeService;
use App\Services\StarterKitModerationService;
use App\Services\StarterKitNotificationService;
use App\Services\StarterKitPickService;
use App\Transformer\Api\NotificationTransformer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

const RSK_KIT = 'https://remote.example/users/maya/collections/1234';
const RSK_PAGE = 'https://remote.example/@maya/collections/1234';

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
    Cache::flush();

    config([
        'instance.enable_cc' => true,
        'federation.activitypub.enabled' => true,
        'pixelfed.starter_kits.enabled' => true,
        'pixelfed.starter_kits.remote' => true,
        'pixelfed.starter_kits.blocked_domains' => '',
        'pixelfed.starter_kits.picks' => '',
    ]);

    foreach (['remote.example', 'other.example'] as $host) {
        Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', $host), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    }

    Cache::put('instances:banned:domains', [], 1209600);
});

function rskUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['is_admin' => false, 'created_at' => now()->subMonth()], $attrs));
    $user->refresh();

    return $user;
}

function rskRemote(string $name, string $host = 'remote.example'): Profile
{
    $url = "https://{$host}/users/{$name}";

    return Profile::factory()->remote()->create([
        'domain' => $host,
        'username' => "@{$name}@{$host}",
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'sharedInbox' => "https://{$host}/inbox",
        'is_private' => false,
        'last_fetched_at' => now(),
    ]);
}

function rskApprove(User $member, string $kitUrl, Profile $curator): FeatureAuthorization
{
    $auth = new FeatureAuthorization;
    $auth->id = SnowflakeService::next();
    $auth->profile_id = $member->profile_id;
    $auth->actor_id = $curator->id;
    $auth->collection_url = $kitUrl;
    $auth->collection_name = 'Film people';
    $auth->state = FeatureAuthorization::STATE_APPROVED;
    $auth->save();

    return $auth;
}

function rskDoc(array $items, array $extra = []): array
{
    return array_merge([
        '@context' => ['https://www.w3.org/ns/activitystreams'],
        'id' => RSK_KIT,
        'type' => 'FeaturedCollection',
        'name' => 'Film people',
        'attributedTo' => 'https://remote.example/users/maya',
        'url' => RSK_PAGE,
        'summary' => '<p>Film shooters from all over.</p>',
        'summaryMap' => ['en' => '<p>Film shooters from all over.</p>'],
        'topic' => ['type' => 'Hashtag', 'href' => 'https://remote.example/tags/film', 'name' => '#film'],
        'sensitive' => false,
        'discoverable' => true,
        'published' => '2026-11-01T10:00:00Z',
        'totalItems' => count($items),
        'orderedItems' => $items,
    ], $extra);
}

function rskItem(string $member, ?string $stamp): array
{
    return array_filter([
        'id' => RSK_KIT.'/items/'.md5($member),
        'type' => 'FeaturedItem',
        'featuredObject' => $member,
        'featureAuthorization' => $stamp,
    ]);
}

function rskStore(array $doc): ?StarterKit
{
    $parsed = RemoteStarterKitService::parse($doc, RSK_KIT);

    return $parsed ? RemoteStarterKitService::store($parsed)['kit'] : null;
}

function rskKit(): array
{
    $owner = rskRemote('maya');
    $ines = rskRemote('ines');
    $kofi = rskRemote('kofi', 'other.example');
    $sneaky = rskRemote('sneaky', 'other.example');
    $agreed = rskUser();
    $notAsked = rskUser();
    rskApprove($agreed, RSK_KIT, $owner);

    $kit = rskStore(rskDoc([
        rskItem($ines->remote_url, 'https://remote.example/users/ines/stamps/1'),
        rskItem($kofi->remote_url, 'https://other.example/users/kofi/stamps/9'),
        rskItem($sneaky->remote_url, 'https://remote.example/stamps/forged'),
        rskItem($agreed->profile->permalink(), url('/users/'.$agreed->username.'/stamps/5')),
        rskItem($notAsked->profile->permalink(), url('/users/'.$notAsked->username.'/stamps/6')),
    ]));

    return compact('kit', 'owner', 'ines', 'kofi', 'sneaky', 'agreed', 'notAsked');
}

it('stores a kit from another server with only the people who agreed', function () {
    ['kit' => $kit, 'owner' => $owner, 'ines' => $ines, 'kofi' => $kofi, 'agreed' => $agreed] = rskKit();

    expect($kit)->not->toBeNull()
        ->and($kit->isRemote())->toBeTrue()
        ->and($kit->uri)->toBe(RSK_KIT)
        ->and($kit->remote_url)->toBe(RSK_PAGE)
        ->and($kit->domain)->toBe('remote.example')
        ->and($kit->profile_id)->toBe($owner->id)
        ->and($kit->name)->toBe('Film people')
        ->and($kit->description)->toBe('Film shooters from all over.')
        ->and($kit->language)->toBe('en')
        ->and($kit->topic)->toBe('film');

    $members = StarterKitItem::query()->where('starter_kit_id', $kit->id)->orderBy('position')->pluck('profile_id')->map(fn ($id) => (int) $id)->all();

    expect($members)->toBe([(int) $ines->id, (int) $kofi->id, (int) $agreed->profile_id])
        ->and(StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('state', '!=', StarterKitItem::STATE_ACCEPTED)->count())->toBe(0);
});

it('rejects documents that are not a kit or not from the server they claim', function () {
    rskRemote('maya');

    expect(rskStore(rskDoc([], ['type' => 'OrderedCollection'])))->toBeNull()
        ->and(rskStore(rskDoc([], ['attributedTo' => 'https://other.example/users/maya'])))->toBeNull()
        ->and(RemoteStarterKitService::parse(rskDoc([], ['id' => 'https://other.example/c/1']), RSK_KIT))->toBeNull()
        ->and(StarterKit::query()->whereNotNull('uri')->count())->toBe(0);
});

it('keeps staff marks and the hidden state when the kit refreshes', function () {
    ['kit' => $kit, 'ines' => $ines] = rskKit();

    StarterKitModerationService::hide($kit);
    StarterKitModerationService::markSensitive($kit->fresh());

    rskStore(rskDoc([rskItem($ines->remote_url, 'https://remote.example/users/ines/stamps/1')], ['name' => 'Film people, renamed']));

    $kit->refresh();

    expect($kit->name)->toBe('Film people, renamed')
        ->and($kit->hidden_at)->not->toBeNull()
        ->and($kit->sensitive)->toBeTrue()
        ->and(StarterKitItem::query()->where('starter_kit_id', $kit->id)->count())->toBe(1)
        ->and(Notification::query()->where('item_type', StarterKit::class)->count())->toBe(0);

    StarterKitModerationService::unmarkSensitive($kit);
    expect($kit->fresh()->sensitive)->toBeFalse();
});

it('shows a kit from another server through the read endpoints only', function () {
    ['kit' => $kit, 'agreed' => $agreed] = rskKit();
    $viewer = rskUser();

    $this->get("/kits/{$kit->id}", ['Accept' => 'application/activity+json'])->assertNotFound();

    Passport::actingAs($viewer, ['read', 'write', 'follow']);
    $res = $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk();

    expect($res->json('remote'))->toBeTrue()
        ->and($res->json('local'))->toBeFalse()
        ->and($res->json('domain'))->toBe('remote.example')
        ->and($res->json('remote_url'))->toBe(RSK_PAGE)
        ->and($res->json('members'))->toHaveCount(3)
        ->and($res->json('is_owner'))->toBeFalse()
        ->and($res->json('feature_id'))->toBeNull()
        ->and($kit->fresh()->opens_count)->toBe(1);

    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk();
    expect($kit->fresh()->opens_count)->toBe(1);

    $this->getJson("/api/v1/collections/{$kit->id}")->assertNotFound();
    $this->putJson("/api/v1/collections/{$kit->id}", ['name' => 'Mine now'])->assertNotFound();

    Passport::actingAs($agreed, ['read', 'write']);
    $mine = $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk();
    expect($mine->json('feature_id'))->not->toBeNull();
});

it('drops a member when they withdraw from a kit on another server', function () {
    ['kit' => $kit, 'agreed' => $agreed] = rskKit();
    $auth = FeatureAuthorization::query()->where('profile_id', $agreed->profile_id)->first();

    FeaturedCollectionService::revoke($auth);

    expect(StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $agreed->profile_id)->exists())->toBeFalse()
        ->and(RemoteStarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $agreed->profile_id)->exists())->toBeTrue();
});

it('resolves a link to a stored kit and lists kits on a remote profile', function () {
    ['kit' => $kit, 'owner' => $owner] = rskKit();
    $viewer = rskUser();
    StarterKit::query()->whereKey($kit->id)->update(['last_fetched_at' => now()->subDays(2)]);

    Passport::actingAs($viewer, ['read', 'write', 'follow']);
    $res = $this->getJson('/api/v1.2/starter-kits/resolve?url='.urlencode(RSK_PAGE))->assertOk();

    expect($res->json('id'))->toBe((string) $kit->id)
        ->and($res->json('remote'))->toBeTrue()
        ->and($res->json('account.id'))->toBe((string) $owner->id);

    Queue::assertPushed(RefreshRemoteStarterKit::class);

    $this->getJson('/api/v1.2/starter-kits/resolve?url='.urlencode('https://pixelfed.test/kits/1'))->assertNotFound();

    $list = $this->getJson("/api/v1.2/accounts/{$owner->id}/starter-kits")->assertOk();
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.id'))->toBe((string) $kit->id)
        ->and($list->json('meta.can_create'))->toBeFalse();
});

it('keeps kits from other servers out of local lists, stats and picks', function () {
    ['kit' => $kit] = rskKit();
    $admin = rskUser(['is_admin' => true]);

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $all = $this->getJson('/api/v1.2/admin/starter-kits')->assertOk();
    $remote = $this->getJson('/api/v1.2/admin/starter-kits?filter=remote')->assertOk();

    expect($all->json('data'))->toHaveCount(0)
        ->and($all->json('stats.total'))->toBe(0)
        ->and($all->json('stats.people'))->toBe(0)
        ->and($all->json('stats.remote'))->toBe(1)
        ->and($remote->json('data'))->toHaveCount(1)
        ->and($remote->json('data.0.remote'))->toBeTrue()
        ->and($remote->json('data.0.domain'))->toBe('remote.example')
        ->and($remote->json('data.0.opens'))->toBe(0);

    $this->postJson("/api/v1.2/admin/starter-kits/{$kit->id}/action", ['action' => 'pick'])->assertStatus(422);
    $this->postJson("/api/v1.2/admin/starter-kits/{$kit->id}/action", ['action' => 'remove'])->assertStatus(422);
    $this->putJson('/api/v1.2/admin/starter-kits/picks', ['ids' => [$kit->id]])->assertStatus(422);

    expect(StarterKitPickService::blocked($kit))->toBe('Kits from other servers cannot be shown to new people.');
});

it('blocks kits from a server and turns them all off with the switch', function () {
    ['kit' => $kit] = rskKit();
    $admin = rskUser(['is_admin' => true]);
    $viewer = rskUser();

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $this->postJson("/api/v1.2/admin/starter-kits/{$kit->id}/action", ['action' => 'block_server'])
        ->assertOk()
        ->assertJsonPath('server_blocked', true);

    expect(RemoteStarterKitService::blockedDomains())->toBe(['remote.example']);

    Passport::actingAs($viewer, ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertNotFound();

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $this->deleteJson('/api/v1.2/admin/starter-kits/blocked-servers/remote.example')
        ->assertOk()
        ->assertJsonPath('blocked_servers', []);

    Passport::actingAs($viewer, ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk();

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $this->putJson('/api/v1.2/admin/starter-kits/settings', [
        'enabled' => true,
        'remote' => false,
        'create_mode' => 'everyone',
        'max_per_account' => 10,
        'max_items' => 25,
    ])->assertOk()->assertJsonPath('remote', false);

    Passport::actingAs($viewer, ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertNotFound();

    $this->postJson("/api/v1.2/admin/starter-kits/{$kit->id}/action", ['action' => 'block_server'])->assertForbidden();
});

it('tells people when someone on another server adds them to a kit', function () {
    ['kit' => $kit, 'owner' => $owner, 'agreed' => $agreed] = rskKit();
    $auth = FeatureAuthorization::query()->where('profile_id', $agreed->profile_id)->first();

    StarterKitNotificationService::notifyRemote($auth, $owner);
    StarterKitNotificationService::notifyRemote($auth, $owner);

    $notices = Notification::query()->where('profile_id', $agreed->profile_id)->where('item_type', FeatureAuthorization::class)->get();
    expect($notices)->toHaveCount(1);

    $json = (new NotificationTransformer)->transform($notices->first());
    expect($json['type'])->toBe('starter_kit')
        ->and($json['starter_kit']['remote'])->toBeTrue()
        ->and($json['starter_kit']['id'])->toBe((string) $kit->id)
        ->and($json['starter_kit']['domain'])->toBe('remote.example')
        ->and($json['starter_kit']['feature_id'])->toBe((string) $auth->id);

    FeaturedCollectionService::revoke($auth);

    expect(Notification::query()->where('item_type', FeatureAuthorization::class)->count())->toBe(0);
});

it('gives featured collections in settings a kit to open here', function () {
    ['kit' => $kit, 'agreed' => $agreed] = rskKit();

    Passport::actingAs($agreed, ['read']);
    $res = $this->getJson('/api/v1.2/settings/privacy/featured')->assertOk();

    expect($res->json('0.collection_url'))->toBe(RSK_KIT)
        ->and($res->json('0.kit_id'))->toBe((string) $kit->id);
});

it('prunes copies nobody opened but keeps hidden ones', function () {
    ['kit' => $kit] = rskKit();
    StarterKit::query()->whereKey($kit->id)->update(['last_viewed_at' => now()->subDays(40)]);

    $hidden = rskStore(rskDoc([], ['id' => 'https://remote.example/users/maya/collections/9', 'url' => null]));
    StarterKit::query()->whereKey($hidden->id)->update(['last_viewed_at' => now()->subDays(40), 'hidden_at' => now()]);

    expect(RemoteStarterKitService::prune(30))->toBe(1)
        ->and(StarterKit::query()->find($kit->id))->toBeNull()
        ->and(StarterKitItem::query()->where('starter_kit_id', $kit->id)->count())->toBe(0)
        ->and(RemoteStarterKitItem::query()->where('starter_kit_id', $kit->id)->count())->toBe(0)
        ->and(StarterKit::query()->find($hidden->id))->not->toBeNull();
});
