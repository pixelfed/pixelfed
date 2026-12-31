<?php

use App\Federation\Handlers\GatedInboxHandler;
use App\Jobs\Federation\DeliverActivityChunk;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Jobs\StatusPipeline\StatusLocalUpdateActivityPubDeliverPipeline;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\GatedConversation;
use App\Models\Instance;
use App\Models\Media;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\StatusHashtag;
use App\Models\User;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\CircleFederationService;
use App\Services\StatusArchiveService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\SigningKey;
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

    circSeedHosts();
});

function circSeedHosts(array $hosts = ['peer.example', 'other.example']): void
{
    $hosts[] = config('pixelfed.domain.app');

    foreach ($hosts as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
}

function circUser(): User
{
    $user = User::factory()->create();
    $user->last_active_at = now();
    $user->save();
    $user->refresh();
    $user->profile->forceFill(['created_at' => now()->subYear()])->saveQuietly();

    return $user->fresh();
}

function circRemote(string $domain = 'peer.example', string $username = 'bob', bool $keys = false): Profile
{
    $actor = "https://{$domain}/users/{$username}";
    $attributes = [
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'key_id' => "{$actor}#main-key",
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'last_fetched_at' => now(),
    ];

    if ($keys) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $attributes['public_key'] = openssl_pkey_get_details($key)['key'];
        Cache::put('circ:private:'.$actor, $private, 3600);
    }

    return Profile::factory()->remote()->create($attributes)->fresh();
}

function circSupports(string ...$domains): void
{
    foreach ($domains as $domain) {
        Instance::create([
            'domain' => $domain,
            'software' => 'pixelfed',
            'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]],
        ]);
    }
}

function circMedia(User $user): Media
{
    return Media::create([
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/'.$user->profile_id.'/'.uniqid().'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);
}

function circMake(User $owner, array $members = [], string $name = 'Close friends'): Circle
{
    $circle = CircleService::create($owner->profile, $name);

    foreach ($members as $member) {
        CircleService::add($circle, $member instanceof User ? $member->profile : $member);
    }

    return $circle->fresh();
}

function circPost(User $owner, Circle $circle, string $audience = 'members')
{
    Passport::actingAs($owner, ['read', 'write']);

    return test()->postJson('/api/v1/statuses', [
        'status' => 'Just us',
        'media_ids' => [circMedia($owner)->id],
        'visibility' => 'circle',
        'circle_id' => $circle->id,
        'circle_audience' => $audience,
    ]);
}

function circFetch($test, Profile $signer, string $path)
{
    $url = rtrim(config('app.url'), '/').$path;
    $key = new SigningKey($signer->key_id, Cache::get('circ:private:'.$signer->remote_url));
    $headers = Rfc9421::sign($key, 'GET', $url, [], ['@method', '@target-uri']);

    return $test->call('GET', $url, [], [], [], [
        'HTTP_ACCEPT' => 'application/activity+json',
        'HTTP_SIGNATURE_INPUT' => $headers['Signature-Input'],
        'HTTP_SIGNATURE' => $headers['Signature'],
    ]);
}

function circSeedFetch(string $url, array $body): void
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));

    Cache::put(ActivityPubFetchService::CACHE_KEY.base64_encode($host).':'.hash('sha256', $url), json_encode($body), 450);
}

function circProcess(array $payload, ?Profile $signer): bool
{
    return GatedInboxHandler::process($payload, fn () => $signer)
        || CircleFederationService::process($payload, fn () => $signer);
}

describe('managing circles', function () {
    it('creates a circle and tells local members they were added', function () {
        $owner = circUser();
        $carol = circUser();
        $mastodon = circRemote('other.example', 'mia');

        Passport::actingAs($owner, ['read', 'write']);

        $res = $this->postJson('/api/v1.2/circles', [
            'name' => 'Close friends',
            'account_ids' => [$carol->profile_id, $mastodon->id, $owner->profile_id],
        ])->assertOk();

        expect($res->json('members_count'))->toBe(1)
            ->and($res->json('skipped'))->toEqualCanonicalizing([(string) $mastodon->id, (string) $owner->profile_id])
            ->and(Notification::where('profile_id', $carol->profile_id)->where('action', CircleService::ADDED_ACTION)->exists())->toBeTrue();
    });

    it('keeps a circle to 25 members', function () {
        $owner = circUser();
        $circle = circMake($owner, collect(range(1, 25))->map(fn () => circUser())->all());

        expect($circle->members_count)->toBe(25)
            ->and(CircleService::add($circle, circUser()->profile))->toBeFalse();
    });

    it('shows a circle and its members to members only', function () {
        $owner = circUser();
        $carol = circUser();
        $stranger = circUser();
        $circle = circMake($owner, [$carol]);

        Passport::actingAs($carol, ['read']);
        $this->getJson("/api/v1.2/circles/{$circle->id}")
            ->assertOk()
            ->assertJsonPath('is_owner', false)
            ->assertJsonCount(2, 'avatars');
        $this->getJson("/api/v1.2/circles/{$circle->id}/members")->assertOk()->assertJsonCount(1);
        $this->getJson('/api/v1.2/circles/memberships')->assertOk()->assertJsonPath('0.id', (string) $circle->id);

        Passport::actingAs($stranger, ['read']);
        $this->getJson("/api/v1.2/circles/{$circle->id}")->assertNotFound();
        $this->getJson("/api/v1.2/circles/{$circle->id}/members")->assertNotFound();
    });

    it('lets members mute and leave, and tells the owner when they leave', function () {
        $owner = circUser();
        $carol = circUser();
        $circle = circMake($owner, [$carol]);

        Passport::actingAs($carol, ['read', 'write']);

        $this->postJson("/api/v1.2/circles/{$circle->id}/mute")->assertOk()->assertJsonPath('muted', true);
        $this->deleteJson("/api/v1.2/circles/{$circle->id}/mute")->assertOk()->assertJsonPath('muted', false);
        $this->postJson("/api/v1.2/circles/{$circle->id}/leave")->assertOk();

        expect(CircleService::isMember($circle->id, $carol->profile_id))->toBeFalse()
            ->and($circle->fresh()->members_count)->toBe(0)
            ->and(Notification::where('profile_id', $owner->profile_id)->where('action', CircleService::LEFT_ACTION)->exists())->toBeTrue();
    });

    it('lets the owner rename, remove members and delete the circle', function () {
        $owner = circUser();
        $carol = circUser();
        $circle = circMake($owner, [$carol]);

        Passport::actingAs($owner, ['read', 'write']);

        $this->patchJson("/api/v1.2/circles/{$circle->id}", ['name' => 'Hiking'])->assertOk()->assertJsonPath('name', 'Hiking');
        $this->deleteJson("/api/v1.2/circles/{$circle->id}/members/{$carol->profile_id}")->assertOk()->assertJsonPath('members_count', 0);
        $this->deleteJson("/api/v1.2/circles/{$circle->id}")->assertOk();

        expect(Circle::count())->toBe(0);
    });

    it('says which accounts can be added', function () {
        $owner = circUser();
        $carol = circUser();
        $mia = circRemote('other.example', 'mia');
        circSupports('peer.example');
        $bob = circRemote();

        Passport::actingAs($owner, ['read']);

        $this->getJson('/api/v1.2/circles/eligibility?'.http_build_query(['account_ids' => [$carol->profile_id, $mia->id, $bob->id, $owner->profile_id]]))
            ->assertOk()
            ->assertJson([
                (string) $carol->profile_id => true,
                (string) $mia->id => false,
                (string) $bob->id => true,
                (string) $owner->profile_id => false,
            ]);
    });
});

describe('circle posts', function () {
    it('keeps a members-only post to the owner and members', function () {
        $owner = circUser();
        $carol = circUser();
        $stranger = circUser();
        $circle = circMake($owner, [$carol]);

        $id = circPost($owner, $circle)->assertOk()->assertJsonPath('circle.audience', 'members')->json('id');
        $status = Status::findOrFail($id);
        $conversation = GatedConversation::where('status_id', $id)->firstOrFail();

        expect($status->scope)->toBe(CircleService::SCOPE)
            ->and($status->visibility)->toBe(CircleService::VISIBILITY)
            ->and($conversation->circle_id)->toBe($circle->id)
            ->and($conversation->policyName())->toBe('circle')
            ->and(StatusService::get($id, false))->toBeNull()
            ->and($circle->fresh()->last_status_at)->not->toBeNull();

        Passport::actingAs($carol, ['read']);
        $this->getJson("/api/v1/statuses/{$id}")
            ->assertOk()
            ->assertJsonPath('visibility', 'private')
            ->assertJsonPath('circle.can_interact', true);

        Passport::actingAs($stranger, ['read']);
        $this->getJson("/api/v1/statuses/{$id}")->assertNotFound();
    });

    it('lets anyone here open a post for everyone, but only members like or comment', function () {
        $owner = circUser();
        $carol = circUser();
        $stranger = circUser();
        $circle = circMake($owner, [$carol]);

        $id = circPost($owner, $circle, 'everyone')->assertOk()->json('id');

        expect(Status::findOrFail($id)->scope)->toBe(CircleService::PUBLIC_SCOPE);

        $this->getJson("/api/v1.2/public/statuses/{$id}")->assertOk();

        Passport::actingAs($stranger, ['read', 'write']);
        $this->getJson("/api/v1/statuses/{$id}")
            ->assertOk()
            ->assertJsonPath('circle.audience', 'everyone')
            ->assertJsonPath('circle.can_interact', false);
        $this->postJson("/api/v1/statuses/{$id}/favourite")->assertNotFound();
        $this->postJson('/api/v1/statuses', ['status' => 'hi', 'in_reply_to_id' => $id])->assertStatus(422);

        Passport::actingAs($carol, ['read', 'write']);
        $this->postJson("/api/v1/statuses/{$id}/favourite")->assertOk();
        $this->postJson('/api/v1/statuses', ['status' => 'lovely', 'in_reply_to_id' => $id])->assertOk();
    });

    it('lists a circle\'s posts for its members, newest first', function () {
        $owner = circUser();
        $carol = circUser();
        $stranger = circUser();
        $circle = circMake($owner, [$carol]);

        $first = circPost($owner, $circle)->json('id');
        $second = circPost($owner, $circle, 'everyone')->json('id');

        Passport::actingAs($carol, ['read']);
        $this->getJson("/api/v1.2/timelines/circle/{$circle->id}")
            ->assertOk()
            ->assertJsonPath('0.id', (string) $second)
            ->assertJsonPath('1.id', (string) $first);

        Passport::actingAs($stranger, ['read']);
        $this->getJson("/api/v1.2/timelines/circle/{$circle->id}")->assertNotFound();
    });

    it('shows posts for everyone on the owner\'s profile, and members-only posts to the owner alone', function () {
        $owner = circUser();
        $carol = circUser();
        $circle = circMake($owner, [$carol]);

        $private = circPost($owner, $circle)->json('id');
        $public = circPost($owner, $circle, 'everyone')->json('id');

        Passport::actingAs($carol, ['read']);
        $ids = collect($this->getJson("/api/v1/accounts/{$owner->profile_id}/statuses")->assertOk()->json())->pluck('id')->all();

        expect($ids)->toContain((string) $public)->and($ids)->not->toContain((string) $private);

        Passport::actingAs($owner, ['read']);
        $ids = collect($this->getJson("/api/v1/accounts/{$owner->profile_id}/statuses")->assertOk()->json())->pluck('id')->all();

        expect($ids)->toContain((string) $public)->and($ids)->toContain((string) $private);
    });

    it('lets only circle members comment on a protected post that picks a circle', function () {
        $owner = circUser();
        $carol = circUser();
        $stranger = circUser();
        $circle = circMake($owner, [$carol]);

        Passport::actingAs($owner, ['read', 'write']);

        $id = $this->postJson('/api/v1/statuses', [
            'status' => 'Open to read',
            'media_ids' => [circMedia($owner)->id],
            'protected_comments' => true,
            'comment_policy' => 'circle',
            'circle_id' => $circle->id,
        ])->assertOk()->json('id');

        expect(Status::findOrFail($id)->scope)->toBe('public');

        Passport::actingAs($stranger, ['read', 'write']);
        $this->postJson('/api/v1/statuses', ['status' => 'hi', 'in_reply_to_id' => $id])->assertStatus(422);

        Passport::actingAs($carol, ['read', 'write']);
        $this->postJson('/api/v1/statuses', ['status' => 'hi', 'in_reply_to_id' => $id])->assertOk();
    });

    it('refuses a circle that is not yours', function () {
        $owner = circUser();
        $other = circUser();
        $circle = circMake($other);

        circPost($owner, $circle)->assertStatus(422);
    });

    it('never archives a circle post, so it can\'t come back to followers', function () {
        $owner = circUser();
        $circle = circMake($owner, [circUser()]);

        $id = circPost($owner, $circle)->assertOk()->json('id');

        StatusArchiveService::archive(Status::findOrFail($id));

        expect(Status::findOrFail($id)->scope)->toBe(CircleService::SCOPE)
            ->and(StatusArchived::where('status_id', $id)->exists())->toBeFalse();
    });

    it('lets the owner edit a circle post without leaving the circle', function () {
        $owner = circUser();
        $member = circUser();
        $outsider = circUser();
        $circle = circMake($owner, [$member]);

        $id = circPost($owner, $circle)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);
        $this->putJson("/api/v1/statuses/{$id}", [
            'status' => "Fixed it #trail @{$member->username} @{$outsider->username}",
        ])
            ->assertOk()
            ->assertJsonPath('visibility', 'private')
            ->assertJsonPath('circle.id', (string) $circle->id);

        expect(Status::findOrFail($id)->scope)->toBe(CircleService::SCOPE)
            ->and(StatusHashtag::where('status_id', $id)->exists())->toBeFalse()
            ->and(Mention::where('status_id', $id)->pluck('profile_id')->map(fn ($pid) => (int) $pid)->all())
            ->toBe([(int) $member->profile_id]);

        Queue::assertPushed(StatusLocalUpdateActivityPubDeliverPipeline::class);
    });

    it('shows the edit history of a circle post only to the circle', function () {
        $owner = circUser();
        $member = circUser();
        $outsider = circUser();
        $circle = circMake($owner, [$member]);

        $id = circPost($owner, $circle)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);
        $this->putJson("/api/v1/statuses/{$id}", ['status' => 'Fixed it'])->assertOk();

        Passport::actingAs($member, ['read']);
        $this->getJson("/api/v1/statuses/{$id}/history")->assertOk()->assertJsonCount(2);

        Passport::actingAs($outsider, ['read']);
        $this->getJson("/api/v1/statuses/{$id}/history")->assertForbidden();
    });

    it('does not let anyone else edit a circle post', function () {
        $owner = circUser();
        $member = circUser();
        $circle = circMake($owner, [$member]);

        $id = circPost($owner, $circle)->assertOk()->json('id');

        Passport::actingAs($member, ['read', 'write']);
        $this->putJson("/api/v1/statuses/{$id}", ['status' => 'Mine now'])->assertForbidden();
    });
});

describe('circle federation', function () {
    it('tells a member on another Pixelfed server they were added and serves the circle to their server only', function () {
        $owner = circUser();
        circSupports('peer.example');
        $bob = circRemote(keys: true);
        $mia = circRemote('other.example', 'mia', true);
        $circle = circMake($owner, [$bob]);

        Queue::assertPushed(DeliverGatedActivity::class, fn ($job) => $job->activity()['type'] === 'Add'
            && $job->activity()['object'] === $bob->remote_url
            && $job->activity()['target'] === $circle->collectionUrl());

        $path = (string) parse_url($circle->collectionUrl(), PHP_URL_PATH);

        circFetch($this, $bob, $path)->assertOk()->assertJsonPath('items', [$bob->remote_url])->assertJsonPath('name', 'Close friends');
        circFetch($this, $mia, $path)->assertNotFound();
    });

    it('delivers a members-only post to members on other servers, addressed to the circle', function () {
        $owner = circUser();
        circSupports('peer.example');
        $bob = circRemote();
        $circle = circMake($owner, [$bob]);
        $id = circPost($owner, $circle)->json('id');

        (new StatusActivityPubDeliver(Status::findOrFail($id)))->handle();

        Queue::assertPushed(DeliverActivityChunk::class, fn ($job) => $job->activity()['type'] === 'Create'
            && $job->inboxes() === [$bob->inbox_url]
            && $job->activity()['object']['to'] === [$circle->collectionUrl()]
            && $job->activity()['object']['cc'] === []
            && $job->activity()['object']['interactionPolicy']['canReply']['automaticApproval'] === [$owner->profile->permalink(), $circle->collectionUrl()]);
    });

    it('removes a member who leaves from another server and tells the owner', function () {
        $owner = circUser();
        circSupports('peer.example');
        $bob = circRemote();
        $circle = circMake($owner, [$bob]);

        expect(circProcess([
            'id' => $bob->remote_url.'#leave/1',
            'type' => 'Leave',
            'actor' => $bob->remote_url,
            'object' => $circle->collectionUrl(),
        ], $bob))->toBeTrue()
            ->and(CircleService::isMember($circle->id, $bob->id))->toBeFalse()
            ->and(Notification::where('profile_id', $owner->profile_id)->where('action', CircleService::LEFT_ACTION)->exists())->toBeTrue();
    });

    it('joins a circle on another server, shows its posts to members and follows the owner\'s changes', function () {
        $bob = circRemote();
        $carol = circUser();
        $stranger = circUser();
        $collection = $bob->remote_url.'/circles/7';

        circSeedFetch($collection, [
            'id' => $collection,
            'type' => 'Collection',
            'attributedTo' => $bob->remote_url,
            'name' => 'Trail crew',
            'items' => [$carol->profile->permalink()],
        ]);

        circProcess([
            'id' => $bob->remote_url.'#circles/7/add/1',
            'type' => 'Add',
            'actor' => $bob->remote_url,
            'object' => $carol->profile->permalink(),
            'target' => $collection,
        ], $bob);

        $circle = Circle::where('remote_url', $collection)->firstOrFail();

        expect($circle->name)->toBe('Trail crew')
            ->and(CircleService::isMember($circle->id, $carol->profile_id))->toBeTrue()
            ->and(Notification::where('profile_id', $carol->profile_id)->where('action', CircleService::ADDED_ACTION)->exists())->toBeTrue();

        $note = [
            'id' => 'https://peer.example/p/bob/1',
            'type' => 'GatedNote',
            'attributedTo' => $bob->remote_url,
            'content' => '<p>Trail update</p>',
            'published' => now()->subMinute()->toAtomString(),
            'to' => [$collection],
            'cc' => [],
            'context' => 'https://peer.example/p/bob/1/context',
            'interactionPolicy' => [
                'canReply' => ['automaticApproval' => [$bob->remote_url, $collection], 'manualApproval' => []],
                'canLike' => ['automaticApproval' => [$bob->remote_url, $collection], 'manualApproval' => []],
            ],
        ];

        circProcess(['id' => $note['id'].'/activity', 'type' => 'Create', 'actor' => $bob->remote_url, 'object' => $note], $bob);

        $root = Status::where('object_url', $note['id'])->firstOrFail();

        expect($root->scope)->toBe(CircleService::SCOPE)
            ->and(GatedConversation::where('status_id', $root->id)->value('circle_id'))->toBe($circle->id);

        Passport::actingAs($carol, ['read']);
        $this->getJson("/api/v1/statuses/{$root->id}")->assertOk();
        $this->getJson("/api/v1.2/timelines/circle/{$circle->id}")->assertOk()->assertJsonPath('0.id', (string) $root->id);

        Passport::actingAs($stranger, ['read']);
        $this->getJson("/api/v1/statuses/{$root->id}")->assertNotFound();

        circProcess([
            'id' => $collection.'#updates/1',
            'type' => 'Update',
            'actor' => $bob->remote_url,
            'object' => ['id' => $collection, 'type' => 'Collection', 'attributedTo' => $bob->remote_url, 'name' => 'Trail friends'],
        ], $bob);

        expect($circle->fresh()->name)->toBe('Trail friends');

        circProcess([
            'id' => $collection.'#remove/1',
            'type' => 'Remove',
            'actor' => $bob->remote_url,
            'object' => $carol->profile->permalink(),
            'target' => $collection,
        ], $bob);

        expect(CircleService::isMember($circle->id, $carol->profile_id))->toBeFalse();

        circProcess(['id' => $collection.'#delete', 'type' => 'Delete', 'actor' => $bob->remote_url, 'object' => $collection], $bob);

        expect(Circle::where('remote_url', $collection)->exists())->toBeFalse();
    });

    it('ignores circle changes from anyone but the owner', function () {
        $bob = circRemote();
        $mallory = circRemote('peer.example', 'mallory');
        $carol = circUser();
        $circle = Circle::create(['profile_id' => $bob->id, 'name' => 'Trail crew', 'remote_url' => $bob->remote_url.'/circles/7', 'scope' => 'private', 'active' => true]);
        CircleProfile::create(['circle_id' => $circle->id, 'profile_id' => $carol->profile_id, 'owner_id' => $bob->id]);

        circProcess(['id' => $mallory->remote_url.'#delete', 'type' => 'Delete', 'actor' => $mallory->remote_url, 'object' => $circle->remote_url], $mallory);
        circProcess([
            'id' => $mallory->remote_url.'#remove/1',
            'type' => 'Remove',
            'actor' => $mallory->remote_url,
            'object' => $carol->profile->permalink(),
            'target' => $circle->remote_url,
        ], $mallory);

        expect(Circle::whereKey($circle->id)->exists())->toBeTrue()
            ->and(CircleService::isMember($circle->id, $carol->profile_id))->toBeTrue();
    });

    it('sends a Leave to the owner when a member here leaves a circle on another server', function () {
        $bob = circRemote();
        $carol = circUser();
        $circle = Circle::create(['profile_id' => $bob->id, 'name' => 'Trail crew', 'remote_url' => $bob->remote_url.'/circles/7', 'scope' => 'private', 'active' => true]);
        CircleProfile::create(['circle_id' => $circle->id, 'profile_id' => $carol->profile_id, 'owner_id' => $bob->id]);

        Passport::actingAs($carol, ['read', 'write']);
        $this->postJson("/api/v1.2/circles/{$circle->id}/leave")->assertOk();

        Queue::assertPushed(DeliverGatedActivity::class, fn ($job) => $job->activity()['type'] === 'Leave'
            && $job->activity()['object'] === $circle->remote_url
            && $job->toProfileId() === (int) $bob->id);
    });
});
