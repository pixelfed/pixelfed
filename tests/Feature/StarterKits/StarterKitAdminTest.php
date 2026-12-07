<?php

use App\Jobs\Federation\DeliverActivityChunk;
use App\Models\Follower;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\User;
use App\Services\StarterKitService;
use App\Transformer\Api\NotificationTransformer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        'pixelfed.starter_kits.enabled' => true,
        'pixelfed.starter_kits.create_mode' => 'everyone',
        'pixelfed.starter_kits.max_items' => 25,
        'pixelfed.starter_kits.max_per_account' => 10,
    ]);

    Cache::put('helpers:url:public-ips:v2:' . hash('xxh128', 'remote.example'), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', [], 1209600);
});

function skaUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['is_admin' => false, 'created_at' => now()->subMonth()], $attrs));
    $user->refresh();

    return $user;
}

function skaKit(User $owner, array $members = [], string $name = 'Film shooters'): StarterKit
{
    return StarterKitService::create($owner->profile, ['name' => $name], array_map(fn(User $u) => (string) $u->profile_id, $members));
}

function skaFollower(User $owner): Profile
{
    $url = 'https://remote.example/users/fan';
    $fan = Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'username' => '@fan@remote.example',
        'remote_url' => $url,
        'inbox_url' => $url . '/inbox',
        'sharedInbox' => 'https://remote.example/inbox',
        'is_private' => false,
        'last_fetched_at' => now(),
    ]);
    Follower::create(['profile_id' => $fan->id, 'following_id' => $owner->profile_id]);

    return $fan;
}

function skaAct($test, User $admin, StarterKit $kit, string $action)
{
    Passport::actingAs($admin, ['admin:read', 'admin:write']);

    return $test->postJson("/api/v1.2/admin/starter-kits/{$kit->id}/action", ['action' => $action]);
}

function skaNotices(User $owner, string $action)
{
    return Notification::query()->where('profile_id', $owner->profile_id)->where('action', $action)->get();
}

it('lists kits with their counts, stats and settings for staff', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    skaKit($owner, [skaUser(), skaUser()]);

    Passport::actingAs($admin, ['admin:read']);
    $res = $this->getJson('/api/v1.2/admin/starter-kits')->assertOk();

    expect($res->json('data'))->toHaveCount(1)
        ->and($res->json('data.0.people'))->toBe(2)
        ->and($res->json('data.0.owner.acct'))->toBe($owner->profile->username)
        ->and($res->json('data.0.hidden'))->toBeFalse()
        ->and($res->json('stats.total'))->toBe(1)
        ->and($res->json('stats.people'))->toBe(2)
        ->and($res->json('settings.create_mode'))->toBe('everyone');
});

it('keeps the admin page from people who are not staff', function () {
    $user = skaUser();
    skaKit(skaUser());

    Passport::actingAs($user, ['admin:read', 'admin:write']);
    $this->getJson('/api/v1.2/admin/starter-kits')->assertForbidden();
});

it('hides a kit from everyone but its owner and tells them', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    $viewer = skaUser();
    skaFollower($owner);
    $kit = skaKit($owner, [skaUser()]);

    skaAct($this, $admin, $kit, 'hide')->assertOk()->assertJsonPath('hidden', true);

    expect($kit->fresh()->hidden_at)->not->toBeNull()
        ->and(skaNotices($owner, 'starter_kit:hidden'))->toHaveCount(1);

    Queue::assertPushed(DeliverActivityChunk::class, fn($job) => ($job->activity()['type'] ?? null) === 'Remove'
        && $job->inboxes() === ['https://remote.example/inbox']);

    Passport::actingAs($viewer, ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertNotFound();
    $this->getJson("/api/v1.2/accounts/{$owner->profile_id}/starter-kits")->assertJsonPath('data', []);

    Passport::actingAs($owner, ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk()->assertJsonPath('hidden_by_staff', true);
    $this->getJson("/api/v1.2/accounts/{$owner->profile_id}/starter-kits")->assertJsonPath('data.0.hidden_by_staff', true);

    app('auth')->shouldUse('web');
    $this->get("/kits/{$kit->id}", ['Accept' => 'application/activity+json'])->assertNotFound();
});

it('shows a hidden kit again and adds it back for other servers', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    skaFollower($owner);
    $kit = skaKit($owner);

    skaAct($this, $admin, $kit, 'hide')->assertOk();
    Queue::fake();
    skaAct($this, $admin, $kit, 'show')->assertOk()->assertJsonPath('hidden', false);

    expect($kit->fresh()->hidden_at)->toBeNull();
    Queue::assertPushed(DeliverActivityChunk::class, fn($job) => ($job->activity()['type'] ?? null) === 'Add');

    Passport::actingAs(skaUser(), ['read']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertOk();
});

it('marks a kit sensitive so its owner cannot turn it off', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    $kit = skaKit($owner);

    skaAct($this, $admin, $kit, 'sensitive')->assertOk()->assertJsonPath('sensitive_by_staff', true);
    expect(skaNotices($owner, 'starter_kit:sensitive'))->toHaveCount(1);

    Passport::actingAs($owner, ['read', 'write']);
    $this->putJson("/api/v1/collections/{$kit->id}", ['sensitive' => false, 'name' => 'Renamed'])->assertOk()
        ->assertJsonPath('collection.sensitive', true)
        ->assertJsonPath('collection.name', 'Renamed');

    skaAct($this, $admin, $kit, 'unsensitive')->assertOk()->assertJsonPath('sensitive', false);
    expect($kit->fresh()->staff_sensitive)->toBeFalse();
});

it('removes a kit and leaves its owner a note with the name', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    $kit = skaKit($owner, [skaUser()], 'Cheap followers here');

    skaAct($this, $admin, $kit, 'remove')->assertOk()->assertJsonPath('removed', true);

    expect(StarterKit::query()->find($kit->id))->toBeNull();

    $notice = skaNotices($owner, 'starter_kit:removed')->first();
    $json = (new NotificationTransformer)->transform($notice);

    expect($json['type'])->toBe('starter_kit_staff')
        ->and($json['starter_kit_staff']['action'])->toBe('removed')
        ->and($json['starter_kit_staff']['name'])->toBe('Cheap followers here')
        ->and($json['starter_kit_staff']['id'])->toBeNull();
});

it('replaces an older notice when staff act on the same kit again', function () {
    $admin = skaUser(['is_admin' => true]);
    $owner = skaUser();
    $kit = skaKit($owner);

    skaAct($this, $admin, $kit, 'hide')->assertOk();
    skaAct($this, $admin, $kit, 'show')->assertOk();
    skaAct($this, $admin, $kit, 'hide')->assertOk();

    expect(skaNotices($owner, 'starter_kit:hidden'))->toHaveCount(1);
});

it('saves settings and applies who can make kits', function () {
    config(['instance.enable_cc' => true]);
    $admin = skaUser(['is_admin' => true]);
    $fresh = skaUser(['created_at' => now()->subDays(2)]);
    $older = skaUser(['created_at' => now()->subDays(30)]);

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $this->putJson('/api/v1.2/admin/starter-kits/settings', [
        'enabled' => true,
        'create_mode' => 'established',
        'max_per_account' => 3,
        'max_items' => 40,
    ])->assertOk()->assertJsonPath('create_mode', 'established')->assertJsonPath('max_items', 40);

    Passport::actingAs($fresh, ['read', 'write']);
    $this->postJson('/api/v1/collections', ['name' => 'Too soon'])->assertForbidden()
        ->assertJsonPath('error', 'You can make starter kits once your account is 7 days old.');
    $this->getJson("/api/v1.2/accounts/{$fresh->profile_id}/starter-kits")
        ->assertJsonPath('meta.can_create', false)
        ->assertJsonPath('meta.create_note', 'You can make starter kits once your account is 7 days old.');

    Passport::actingAs($older, ['read', 'write']);
    $this->postJson('/api/v1/collections', ['name' => 'Fine'])->assertOk();

    expect(StarterKitService::maxItems())->toBe(40);
});

it('refuses settings outside the limits', function () {
    $admin = skaUser(['is_admin' => true]);

    Passport::actingAs($admin, ['admin:read', 'admin:write']);
    $this->putJson('/api/v1.2/admin/starter-kits/settings', [
        'enabled' => true,
        'create_mode' => 'sometimes',
        'max_per_account' => 0,
        'max_items' => StarterKitService::ITEMS_CEILING + 1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['create_mode', 'max_per_account', 'max_items']);
});

it('hides every kit when kits are turned off', function () {
    $owner = skaUser();
    $kit = skaKit($owner);

    config(['pixelfed.starter_kits.enabled' => false]);

    $this->getJson('/api/v2/config')->assertOk()->assertJsonPath('features.starter_kits', false);

    Passport::actingAs($owner, ['read', 'write']);
    $this->getJson("/api/v1.2/starter-kits/{$kit->id}")->assertNotFound();
    $this->getJson("/api/v1.2/accounts/{$owner->profile_id}/starter-kits")->assertJsonPath('data', []);
    $this->postJson('/api/v1/collections', ['name' => 'Another'])->assertForbidden();
});

it('counts follows from Follow all once per person', function () {
    $owner = skaUser();
    $members = [skaUser(), skaUser()];
    $fan = skaUser();
    $kit = skaKit($owner, $members);

    Passport::actingAs($fan, ['read', 'write', 'follow']);
    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/follow-all")->assertOk();
    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/follow-all")->assertOk();

    expect($kit->fresh()->follows_count)->toBe(2)
        ->and(DB::table('starter_kit_follows')->where('starter_kit_id', $kit->id)->count())->toBe(2);
});

it('counts a single follow from a kit page only when it happened', function () {
    $owner = skaUser();
    $member = skaUser();
    $stranger = skaUser();
    $fan = skaUser();
    $kit = skaKit($owner, [$member]);

    Passport::actingAs($fan, ['read', 'write', 'follow']);
    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/followed", ['account_id' => (string) $member->profile_id])
        ->assertOk()->assertJsonPath('counted', false);

    Follower::create(['profile_id' => $fan->profile_id, 'following_id' => $member->profile_id]);
    Follower::create(['profile_id' => $fan->profile_id, 'following_id' => $stranger->profile_id]);

    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/followed", ['account_id' => (string) $member->profile_id])
        ->assertOk()->assertJsonPath('counted', true);
    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/followed", ['account_id' => (string) $member->profile_id])
        ->assertOk()->assertJsonPath('counted', false);
    $this->postJson("/api/v1.2/starter-kits/{$kit->id}/followed", ['account_id' => (string) $stranger->profile_id])
        ->assertOk()->assertJsonPath('counted', false);

    expect($kit->fresh()->follows_count)->toBe(1);
});
