<?php

use App\Federation\Handlers\GatedInboxHandler;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\Instance;
use App\Models\Media;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Models\UserFilter;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\CircleFederationService;
use App\Services\GatedConversationService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::fake();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
    ]);

    foreach (['peer.example', config('pixelfed.domain.app')] as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
});

function cbkUser(): User
{
    $user = User::factory()->create();
    $user->last_active_at = now();
    $user->save();
    $user->refresh();
    $user->profile->forceFill(['created_at' => now()->subYear()])->saveQuietly();

    return $user->fresh();
}

function cbkRemote(string $username = 'bob'): Profile
{
    $actor = "https://peer.example/users/{$username}";

    Instance::firstOrCreate(['domain' => 'peer.example'], [
        'software' => 'pixelfed',
        'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]],
    ]);

    return Profile::factory()->remote()->create([
        'domain' => 'peer.example',
        'username' => "@{$username}@peer.example",
        'remote_url' => $actor,
        'key_id' => "{$actor}#main-key",
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => 'https://peer.example/inbox',
        'last_fetched_at' => now(),
    ])->fresh();
}

function cbkBlock(int $blocker, int $blocked): void
{
    UserFilter::create([
        'user_id' => $blocker,
        'filterable_id' => $blocked,
        'filterable_type' => Profile::class,
        'filter_type' => 'block',
    ]);
}

function cbkCircle(User $owner, array $members = []): Circle
{
    $circle = CircleService::create($owner->profile, 'Close friends');

    foreach ($members as $member) {
        CircleService::add($circle, $member instanceof User ? $member->profile : $member);
    }

    return $circle->fresh();
}

function cbkPost(User $owner, Circle $circle, string $audience = 'members'): string
{
    Passport::actingAs($owner, ['read', 'write']);

    $media = Media::create([
        'profile_id' => $owner->profile_id,
        'user_id' => $owner->id,
        'media_path' => 'public/m/_v2/'.$owner->profile_id.'/'.uniqid().'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return (string) test()->postJson('/api/v1/statuses', [
        'status' => 'Just us',
        'media_ids' => [$media->id],
        'visibility' => 'circle',
        'circle_id' => $circle->id,
        'circle_audience' => $audience,
    ])->assertOk()->json('id');
}

function cbkAdded(int $profileId, Circle $circle): bool
{
    return Notification::query()
        ->where('profile_id', $profileId)
        ->where('action', CircleService::ADDED_ACTION)
        ->where('item_id', $circle->id)
        ->exists();
}

it('will not add someone who blocked you or someone you blocked', function () {
    $owner = cbkUser();
    $blocksOwner = cbkUser();
    $blockedByOwner = cbkUser();
    $friend = cbkUser();

    cbkBlock($blocksOwner->profile_id, $owner->profile_id);
    cbkBlock($owner->profile_id, $blockedByOwner->profile_id);

    Passport::actingAs($owner, ['read', 'write']);

    $ids = [$blocksOwner->profile_id, $blockedByOwner->profile_id, $friend->profile_id];

    $this->getJson('/api/v1.2/circles/eligibility?'.http_build_query(['account_ids' => $ids]))
        ->assertOk()
        ->assertExactJson([
            (string) $blocksOwner->profile_id => false,
            (string) $blockedByOwner->profile_id => false,
            (string) $friend->profile_id => true,
        ]);

    $response = $this->postJson('/api/v1.2/circles', ['name' => 'Close friends', 'account_ids' => $ids])
        ->assertOk()
        ->assertJsonPath('members_count', 1);

    $circle = Circle::findOrFail($response->json('id'));

    expect($response->json('skipped'))->toEqualCanonicalizing([(string) $blocksOwner->profile_id, (string) $blockedByOwner->profile_id])
        ->and(cbkAdded($blocksOwner->profile_id, $circle))->toBeFalse()
        ->and(cbkAdded($friend->profile_id, $circle))->toBeTrue();
});

it('quietly takes someone out of your circle when you block them', function () {
    $owner = cbkUser();
    $member = cbkUser();
    $circle = cbkCircle($owner, [$member]);

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1/accounts/{$member->profile_id}/block")->assertOk();

    expect(CircleService::isMember($circle->id, $member->profile_id))->toBeFalse()
        ->and($circle->fresh()->members_count)->toBe(0)
        ->and(cbkAdded($member->profile_id, $circle))->toBeFalse()
        ->and(Notification::where('action', CircleService::LEFT_ACTION)->exists())->toBeFalse();
});

it('takes you out of a circle when you block its owner, without telling them', function () {
    $owner = cbkUser();
    $member = cbkUser();
    $circle = cbkCircle($owner, [$member]);

    Passport::actingAs($member, ['read', 'write']);
    $this->postJson("/api/v1/accounts/{$owner->profile_id}/block")->assertOk();

    expect(CircleService::isMember($circle->id, $member->profile_id))->toBeFalse()
        ->and(Notification::where('profile_id', $owner->profile_id)->where('action', CircleService::LEFT_ACTION)->exists())->toBeFalse();

    Passport::actingAs($member, ['read']);
    $this->getJson("/api/v1.2/timelines/circle/{$circle->id}")->assertNotFound();
});

it('tells the other server when someone blocked in your circle lives there', function () {
    $owner = cbkUser();
    $bob = cbkRemote();
    $circle = cbkCircle($owner, [$bob]);

    Queue::fake();

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1/accounts/{$bob->id}/block")->assertOk();

    expect(CircleService::isMember($circle->id, $bob->id))->toBeFalse();

    Queue::assertPushed(DeliverGatedActivity::class, fn (DeliverGatedActivity $job) => $job->activity()['type'] === 'Remove'
        && $job->toProfileId() === (int) $bob->id);
});

it('leaves a circle on another server when you block its owner', function () {
    $carol = cbkUser();
    $bob = cbkRemote();
    $circle = Circle::create([
        'profile_id' => $bob->id,
        'name' => 'Trail crew',
        'remote_url' => $bob->remote_url.'/circles/7',
        'scope' => 'private',
        'active' => true,
        'members_count' => 1,
    ]);
    CircleProfile::create(['circle_id' => $circle->id, 'profile_id' => $carol->profile_id, 'owner_id' => $bob->id]);

    Queue::fake();

    Passport::actingAs($carol, ['read', 'write']);
    $this->postJson("/api/v1/accounts/{$bob->id}/block")->assertOk();

    expect(CircleService::isMember($circle->id, $carol->profile_id))->toBeFalse();

    Queue::assertPushed(DeliverGatedActivity::class, fn (DeliverGatedActivity $job) => $job->activity()['type'] === 'Leave'
        && $job->activity()['object'] === $circle->remote_url);
});

it('ignores a circle on another server that tries to add someone who blocked its owner', function () {
    $carol = cbkUser();
    $bob = cbkRemote();
    $collection = $bob->remote_url.'/circles/9';

    cbkBlock($carol->profile_id, $bob->id);

    Cache::put(
        ActivityPubFetchService::CACHE_KEY.base64_encode('peer.example').':'.hash('sha256', $collection),
        json_encode([
            'id' => $collection,
            'type' => 'Collection',
            'attributedTo' => $bob->remote_url,
            'name' => 'Trail crew',
            'items' => [$carol->profile->permalink()],
        ]),
        450
    );

    $payload = [
        'id' => $bob->remote_url.'#circles/9/add/1',
        'type' => 'Add',
        'actor' => $bob->remote_url,
        'object' => $carol->profile->permalink(),
        'target' => $collection,
    ];

    GatedInboxHandler::process($payload, fn () => $bob) || CircleFederationService::process($payload, fn () => $bob);

    $circle = Circle::where('remote_url', $collection)->first();

    expect($circle === null || ! CircleService::isMember($circle->id, $carol->profile_id))->toBeTrue()
        ->and(Notification::where('profile_id', $carol->profile_id)->where('action', CircleService::ADDED_ACTION)->exists())->toBeFalse();
});

it('shows a fresh like count on a circle post after a like is processed', function () {
    $owner = cbkUser();
    $member = cbkUser();
    $circle = cbkCircle($owner, [$member]);

    $id = cbkPost($owner, $circle);

    expect(StatusService::getCircle($id)['favourites_count'])->toBe(0);

    Status::whereKey($id)->update(['likes_count' => 3]);
    StatusService::refresh($id);

    expect(StatusService::getCircle($id)['favourites_count'])->toBe(3);
});

it('says only the circle can comment when someone outside it tries', function () {
    $owner = cbkUser();
    $outsider = cbkUser();
    $circle = cbkCircle($owner);

    $id = cbkPost($owner, $circle, 'everyone');

    $decision = GatedConversationService::decide(GatedConversationService::get($id), $outsider->profile);

    expect($decision['decision'])->toBe(GatedConversationService::NO)
        ->and($decision['message'])->toBe('Only people in the circle can comment on this post.');
});
