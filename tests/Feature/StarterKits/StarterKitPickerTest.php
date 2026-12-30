<?php

use App\Models\Follower;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Models\UserFilter;
use App\Models\UserSetting;
use App\Services\ConfigCacheService;
use App\Services\FeaturedCollectionService;
use App\Services\StarterKitService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
    Cache::flush();

    config([
        'instance.enable_cc' => true,
        'federation.activitypub.enabled' => true,
        'pixelfed.starter_kits.enabled' => true,
        'pixelfed.starter_kits.create_mode' => 'everyone',
        'pixelfed.starter_kits.max_items' => 25,
        'pixelfed.starter_kits.max_per_account' => 10,
    ]);

    Cache::put('instances:banned:domains', [], 1209600);
});

function pkrUser(?string $policy = null, array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['is_admin' => false, 'created_at' => now()->subMonth()], $attrs));
    $user->refresh();

    if ($policy !== null) {
        UserSetting::query()->updateOrCreate(['user_id' => $user->id], ['can_feature' => $policy]);
        FeaturedCollectionService::forgetPolicy((int) $user->profile_id);
    }

    return $user;
}

function pkrRemote(string $username, ?array $approval): Profile
{
    $url = "https://remote.example/users/{$username}";

    return Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'username' => "@{$username}@remote.example",
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'sharedInbox' => 'https://remote.example/inbox',
        'followers_url' => $url.'/followers',
        'is_private' => false,
        'last_fetched_at' => now(),
        'feature_approval' => $approval,
    ]);
}

function pkrKit(User $owner, array $members = [], string $name = 'Film shooters'): StarterKit
{
    return StarterKitService::create($owner->profile, ['name' => $name], array_map(fn (User $u) => (string) $u->profile_id, $members));
}

function pkrPicker($test, User $viewer, int|string $accountId)
{
    Passport::actingAs($viewer, ['read']);

    return $test->getJson('/api/v1.2/starter-kits/picker?account_id='.$accountId);
}

it('lists your kits with where the account already is', function () {
    $owner = pkrUser();
    $target = pkrUser('everyone');
    $friend = pkrUser();
    $older = pkrKit($owner, [$friend, $target], 'Film shooters');
    $newer = pkrKit($owner, [$friend], 'Night walks');

    $res = pkrPicker($this, $owner, $target->profile_id)->assertOk();

    expect($res->json('available'))->toBeTrue()
        ->and($res->json('decision'))->toBe('automatic')
        ->and($res->json('consent'))->toBeNull()
        ->and($res->json('reason'))->toBeNull()
        ->and($res->json('can_create'))->toBeTrue()
        ->and($res->json('max_items'))->toBe(25)
        ->and(collect($res->json('kits'))->pluck('id')->all())->toBe([(string) $newer->id, (string) $older->id])
        ->and($res->json('kits.0.item'))->toBeNull()
        ->and($res->json('kits.0.item_count'))->toBe(1)
        ->and($res->json('kits.0.faces.0.id'))->toBe((string) $friend->profile_id)
        ->and($res->json('kits.1.item.state'))->toBe('accepted')
        ->and($res->json('kits.1.item_count'))->toBe(2)
        ->and($res->json('kits.1.faces'))->toHaveCount(2);
});

it('adds and removes through the existing collection endpoints', function () {
    $owner = pkrUser();
    $target = pkrUser('everyone');
    $kit = pkrKit($owner, [pkrUser()]);

    Passport::actingAs($owner, ['read', 'write']);
    $item = $this->postJson("/api/v1/collections/{$kit->id}/items", ['account_id' => $target->profile_id])->assertOk()->json('collection_item');

    expect($item['state'])->toBe('accepted');
    pkrPicker($this, $owner, $target->profile_id)->assertJsonPath('kits.0.item.id', $item['id']);

    Passport::actingAs($owner, ['read', 'write']);
    $this->deleteJson("/api/v1/collections/{$kit->id}/items/{$item['id']}")->assertOk();

    pkrPicker($this, $owner, $target->profile_id)->assertJsonPath('kits.0.item', null)->assertJsonPath('kits.0.item_count', 1);
});

it('is not offered on your own profile, for blocked accounts or when kits are off', function () {
    $owner = pkrUser();
    $blocked = pkrUser('everyone');
    $blocker = pkrUser('everyone');
    UserFilter::create(['user_id' => $owner->profile_id, 'filterable_id' => $blocked->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);
    UserFilter::create(['user_id' => $blocker->profile_id, 'filterable_id' => $owner->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);

    pkrPicker($this, $owner, $owner->profile_id)->assertOk()->assertExactJson(['available' => false]);
    pkrPicker($this, $owner, $blocked->profile_id)->assertOk()->assertExactJson(['available' => false]);
    pkrPicker($this, $owner, $blocker->profile_id)->assertOk()->assertExactJson(['available' => false]);

    ConfigCacheService::put('pixelfed.starter_kits.enabled', false);

    pkrPicker($this, $owner, pkrUser('everyone')->profile_id)->assertOk()->assertExactJson(['available' => false]);
});

it('needs a signed in viewer', function () {
    $this->getJson('/api/v1.2/starter-kits/picker?account_id='.pkrUser()->profile_id)->assertUnauthorized();
});

it('explains why an account can not be added', function () {
    $owner = pkrUser();
    pkrKit($owner, [pkrUser()]);
    $closed = pkrUser('nobody');
    $followersOnly = pkrUser('followers');
    $unknown = pkrRemote('ama', ['automatic' => ['unsupported_policy'], 'manual' => []]);
    $following = pkrRemote('yaw', ['automatic' => ['following'], 'manual' => []]);

    pkrPicker($this, $owner, $closed->profile_id)->assertJsonPath('reason', 'nobody')->assertJsonPath('consent', 'nobody');
    pkrPicker($this, $owner, $followersOnly->profile_id)->assertJsonPath('reason', 'followers');
    pkrPicker($this, $owner, $unknown->id)->assertJsonPath('reason', 'unknown')->assertJsonPath('decision', 'unknown');
    pkrPicker($this, $owner, $following->id)->assertJsonPath('reason', 'following');

    Follower::create(['profile_id' => $owner->profile_id, 'following_id' => $followersOnly->profile_id]);

    pkrPicker($this, $owner, $followersOnly->profile_id)->assertJsonPath('reason', null)->assertJsonPath('decision', 'automatic');
});

it('says when the server has no starter kits', function () {
    $owner = pkrUser();
    pkrKit($owner, [pkrUser()]);
    $missing = pkrRemote('kofi', null);
    $missing->forceFill(['remote_url' => null])->save();

    pkrPicker($this, $owner, $missing->id)->assertJsonPath('reason', 'missing')->assertJsonPath('decision', 'missing');
});

it('keeps the picker open when they are already in one of your kits', function () {
    $owner = pkrUser();
    $target = pkrUser('everyone');
    pkrKit($owner, [$target]);
    pkrKit($owner, [pkrUser()], 'Second');

    UserSetting::query()->where('user_id', $target->id)->update(['can_feature' => 'nobody']);
    FeaturedCollectionService::forgetPolicy((int) $target->profile_id);

    pkrPicker($this, $owner, $target->profile_id)
        ->assertJsonPath('reason', null)
        ->assertJsonPath('consent', 'nobody')
        ->assertJsonPath('kits.1.item.state', 'accepted');
});

it('explains when you can not make your first kit', function () {
    $target = pkrUser('everyone');

    ConfigCacheService::put('pixelfed.starter_kits.create_mode', 'established');
    pkrPicker($this, pkrUser(null, ['created_at' => now()]), $target->profile_id)->assertJsonPath('reason', 'new_account')->assertJsonPath('can_create', false);
    pkrPicker($this, pkrUser(), $target->profile_id)->assertJsonPath('reason', null)->assertJsonPath('can_create', true);

    ConfigCacheService::put('pixelfed.starter_kits.create_mode', 'staff');
    pkrPicker($this, pkrUser(), $target->profile_id)->assertJsonPath('reason', 'staff');

    ConfigCacheService::put('pixelfed.starter_kits.create_mode', 'nobody');
    pkrPicker($this, pkrUser(), $target->profile_id)->assertExactJson(['available' => false]);
});

it('says when every kit is full and no more can be made', function () {
    config(['pixelfed.starter_kits.max_items' => 1, 'pixelfed.starter_kits.max_per_account' => 2]);
    $owner = pkrUser();
    $target = pkrUser('everyone');
    pkrKit($owner, [pkrUser()], 'One');

    pkrPicker($this, $owner, $target->profile_id)->assertJsonPath('reason', null)->assertJsonPath('can_create', true);

    pkrKit($owner, [pkrUser()], 'Two');

    pkrPicker($this, $owner, $target->profile_id)->assertJsonPath('reason', 'full')->assertJsonPath('can_create', false);
});

it('leaves the picker open to show per kit reasons', function () {
    config(['pixelfed.starter_kits.max_per_account' => 1]);
    $owner = pkrUser();
    $target = pkrUser('everyone');
    $kit = pkrKit($owner, [$target]);

    StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $target->profile_id)->update(['state' => StarterKitItem::STATE_REVOKED]);

    pkrPicker($this, $owner, $target->profile_id)
        ->assertJsonPath('reason', null)
        ->assertJsonPath('kits.0.item.state', 'revoked');
});

it('gives the reason in kit editor search results', function () {
    $owner = pkrUser();
    pkrUser('followers', ['username' => 'kwesi']);

    Passport::actingAs($owner, ['read']);

    $this->getJson('/api/v1.2/starter-kits/people?q=kwesi')
        ->assertOk()
        ->assertJsonPath('data.0.decision', 'denied')
        ->assertJsonPath('data.0.reason', 'followers');
});
