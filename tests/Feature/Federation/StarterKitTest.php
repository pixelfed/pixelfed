<?php

use App\Jobs\Federation\DeliverActivityChunk;
use App\Models\FeatureAuthorization;
use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Models\UserFilter;
use App\Models\UserSetting;
use App\Jobs\ProfilePipeline\RefreshRemoteProfile;
use App\Services\FeaturedCollectionService;
use App\Services\RemoteActorRefresher;
use App\Services\StarterKitConsentService;
use App\Services\StarterKitFederationService;
use App\Services\StarterKitService;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
        'pixelfed.starter_kits.max_items' => 25,
        'pixelfed.starter_kits.max_per_account' => 10,
    ]);

    foreach (['remote.example', 'elsewhere.example'] as $host) {
        Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', $host), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    }

    Cache::put('instances:banned:domains', [], 1209600);
});

function skUser(?string $policy = null): User
{
    $user = User::factory()->create();
    $user->refresh();

    if ($policy !== null) {
        UserSetting::query()->updateOrCreate(['user_id' => $user->id], ['can_feature' => $policy]);
        FeaturedCollectionService::forgetPolicy((int) $user->profile_id);
    }

    return $user;
}

function skRemote(string $username, ?array $approval = ['automatic' => ['public'], 'manual' => []], string $host = 'remote.example'): Profile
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
        'feature_approval' => $approval,
    ]);
}

function skFollower(User $user): Profile
{
    $follower = skRemote('fan', null);
    Follower::create(['profile_id' => $follower->id, 'following_id' => $user->profile_id]);

    return $follower;
}

function skSent(string $type, ?Closure $check = null): array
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

function skFakeRefresher(?array $policy): RemoteActorRefresher
{
    $refresher = new class extends RemoteActorRefresher
    {
        public array $fetched = [];

        public ?array $policy = null;

        protected function fetch(Profile $profile): ?Profile
        {
            $this->fetched[] = (int) $profile->id;
            $profile->forceFill(['feature_approval' => $this->policy, 'last_fetched_at' => now()])->save();

            return $profile->fresh();
        }
    };

    $refresher->policy = $policy;
    app()->instance(RemoteActorRefresher::class, $refresher);

    return $refresher;
}

function skKit(User $owner, array $accounts = [], array $attrs = []): StarterKit
{
    return StarterKitService::create($owner->profile, ['name' => 'Film shooters', ...$attrs], array_map(fn ($p) => $p instanceof User ? $p->profile_id : $p->id, $accounts));
}

describe('making kits through the Mastodon API', function () {
    it('creates a kit with local accounts and features them right away', function () {
        $owner = skUser();
        $member = skUser();
        skFollower($owner);
        Passport::actingAs($owner, ['read', 'write']);

        $res = $this->postJson('/api/v1/collections', [
            'name' => 'Film shooters',
            'description' => 'Real film, kind folks.',
            'tag_name' => '#filmphotography',
            'language' => 'en',
            'account_ids' => [(string) $member->profile_id],
        ])->assertOk();

        $kit = StarterKit::query()->findOrFail($res->json('collection.id'));
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();

        expect($res->json('collection.name'))->toBe('Film shooters')
            ->and($res->json('collection.tag.name'))->toBe('filmphotography')
            ->and($res->json('collection.layout'))->toBe('cards')
            ->and($res->json('collection.items.0.state'))->toBe('accepted')
            ->and($res->json('collection.items.0.account_id'))->toBe((string) $member->profile_id)
            ->and($item->feature_authorization_id)->not->toBeNull()
            ->and(Notification::query()->where('profile_id', $member->profile_id)->where('action', 'starter_kit')->count())->toBe(1);

        $add = skSent('Add', fn ($a) => ($a['object']['type'] ?? null) === 'FeaturedCollection');

        expect($add)->toHaveCount(1)
            ->and($add[0]['activity']['target'])->toBe($owner->profile->permalink('/featured_collections'))
            ->and($add[0]['activity']['object']['orderedItems'][0]['featuredObject'])->toBe($member->profile->permalink())
            ->and($add[0]['inboxes'])->toBe(['https://remote.example/inbox']);
    });

    it('refuses accounts that do not allow starter kits', function () {
        $owner = skUser();
        $closed = skUser('nobody');
        $followersOnly = skUser('followers');
        $unknown = skRemote('mallory', null);
        Passport::actingAs($owner, ['read', 'write']);

        $this->postJson('/api/v1/collections', ['name' => 'Nope', 'account_ids' => [$closed->profile_id]])->assertForbidden();
        $this->postJson('/api/v1/collections', ['name' => 'Nope', 'account_ids' => [$followersOnly->profile_id]])->assertForbidden();
        $this->postJson('/api/v1/collections', ['name' => 'Nope', 'account_ids' => [$unknown->id]])->assertForbidden();

        Follower::create(['profile_id' => $owner->profile_id, 'following_id' => $followersOnly->profile_id]);

        $this->postJson('/api/v1/collections', ['name' => 'Yes', 'account_ids' => [$followersOnly->profile_id]])->assertOk();

        expect(StarterKit::query()->count())->toBe(1);
    });

    it('limits kits per account and accounts per kit', function () {
        config(['pixelfed.starter_kits.max_items' => 2, 'pixelfed.starter_kits.max_per_account' => 2]);
        $owner = skUser();
        $members = [skUser(), skUser(), skUser()];
        Passport::actingAs($owner, ['read', 'write']);

        $this->postJson('/api/v1/collections', ['name' => 'Too many', 'account_ids' => array_map(fn ($u) => $u->profile_id, $members)])->assertStatus(422);

        $id = $this->postJson('/api/v1/collections', ['name' => 'One'])->assertOk()->json('collection.id');
        $this->postJson('/api/v1/collections', ['name' => 'Two'])->assertOk();
        $this->postJson('/api/v1/collections', ['name' => 'Three'])->assertStatus(422);

        $this->postJson("/api/v1/collections/{$id}/items", ['account_id' => $members[0]->profile_id])->assertOk();
        $this->postJson("/api/v1/collections/{$id}/items", ['account_id' => $members[1]->profile_id])->assertOk();
        $this->postJson("/api/v1/collections/{$id}/items", ['account_id' => $members[2]->profile_id])->assertStatus(422);
        $this->postJson("/api/v1/collections/{$id}/items", [])->assertStatus(422)->assertJsonPath('error', '`account_id` parameter is missing');
    });

    it('shows a kit with its accounts and hides unlisted kits from the profile list', function () {
        $owner = skUser();
        $member = skUser();
        $listed = skKit($owner, [$member]);
        $unlisted = skKit($owner, [], ['name' => 'Quiet', 'discoverable' => false]);

        $show = $this->getJson('/api/v1/collections/'.$unlisted->id)->assertOk();
        expect($show->json('collection.discoverable'))->toBeFalse()
            ->and($show->json('accounts.0.id'))->toBe((string) $owner->profile_id);

        $show = $this->getJson('/api/v1/collections/'.$listed->id)->assertOk();
        expect(collect($show->json('accounts'))->pluck('id')->all())->toBe([(string) $owner->profile_id, (string) $member->profile_id]);

        expect(collect($this->getJson('/api/v1/accounts/'.$owner->profile_id.'/collections')->json('collections'))->pluck('id')->all())
            ->toBe([(string) $listed->id]);

        Passport::actingAs($owner, ['read']);

        expect($this->getJson('/api/v1/accounts/'.$owner->profile_id.'/collections')->json('collections'))->toHaveCount(2);
    });

    it('federates edits but not layout changes', function () {
        $owner = skUser();
        skFollower($owner);
        $kit = skKit($owner);
        Passport::actingAs($owner, ['read', 'write']);

        $this->patchJson('/api/v1/collections/'.$kit->id, ['layout' => 'faces'])->assertOk()->assertJsonPath('collection.layout', 'faces');
        expect(skSent('Update', fn () => true))->toHaveCount(0);

        $this->patchJson('/api/v1/collections/'.$kit->id, ['name' => 'Film friends'])->assertOk()->assertJsonPath('collection.name', 'Film friends');
        expect(skSent('Update', fn ($a) => $a['object']['name'] === 'Film friends'))->toHaveCount(1);
    });

    it('sends Remove and drops stamps when a kit is deleted', function () {
        $owner = skUser();
        $member = skUser();
        skFollower($owner);
        $kit = skKit($owner, [$member]);
        Passport::actingAs($owner, ['read', 'write']);

        $this->deleteJson('/api/v1/collections/'.$kit->id)->assertOk();

        expect(StarterKit::query()->count())->toBe(0)
            ->and(FeatureAuthorization::query()->count())->toBe(0)
            ->and(skSent('Remove', fn ($a) => $a['object'] === StarterKitFederationService::id($kit) && $a['target'] === $owner->profile->permalink('/featured_collections')))->toHaveCount(1);
    });

    it('lets a member take themselves out and only lists kits they are in for themselves', function () {
        $owner = skUser();
        $member = skUser();
        skFollower($owner);
        $kit = skKit($owner, [$member]);
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();

        Passport::actingAs($member, ['read', 'write']);

        expect($this->getJson('/api/v1/accounts/'.$member->profile_id.'/in_collections')->json('collections.0.id'))->toBe((string) $kit->id);
        $this->getJson('/api/v1/accounts/'.$owner->profile_id.'/in_collections')->assertForbidden();

        $this->postJson('/api/v1/collections/'.$kit->id.'/items/'.$item->id.'/revoke')->assertOk();

        expect($item->fresh()->state)->toBe(StarterKitItem::STATE_REVOKED)
            ->and(FeatureAuthorization::query()->find($item->feature_authorization_id)->isRevoked())->toBeTrue()
            ->and(skSent('Remove', fn ($a) => $a['object'] === StarterKitFederationService::itemId($item)))->toHaveCount(1)
            ->and(Notification::query()->where('action', 'starter_kit')->count())->toBe(0)
            ->and(StarterKitFederationService::document($kit->fresh())['orderedItems'])->toBe([]);

        Passport::actingAs($owner, ['read', 'write']);
        $this->postJson('/api/v1/collections/'.$kit->id.'/items', ['account_id' => $member->profile_id])->assertForbidden();
    });

    it('tells Mastodon apps who they can add', function () {
        $viewer = skUser();
        $open = skUser();
        $closed = skUser('nobody');
        $unknown = skRemote('mallory', null);

        Passport::actingAs($viewer, ['read']);

        $this->getJson('/api/v1/accounts/'.$open->profile_id)->assertOk()
            ->assertJsonPath('feature_approval.automatic', ['public'])
            ->assertJsonPath('feature_approval.current_user', 'automatic');
        $this->getJson('/api/v1/accounts/'.$closed->profile_id)->assertOk()
            ->assertJsonPath('feature_approval.automatic', [])
            ->assertJsonPath('feature_approval.current_user', 'denied');
        $this->getJson('/api/v1/accounts/'.$unknown->id)->assertOk()
            ->assertJsonPath('feature_approval.current_user', 'missing');
    });
});

describe('remote members', function () {
    it('asks remote accounts first and adds them once their server accepts', function () {
        $owner = skUser();
        skFollower($owner);
        $remote = skRemote('kofi');

        $kit = skKit($owner, [$remote]);
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();

        $request = skSent('FeatureRequest');

        expect($item->state)->toBe(StarterKitItem::STATE_PENDING)
            ->and($request)->toHaveCount(1)
            ->and($request[0]['activity']['id'])->toBe($item->activity_uri)
            ->and($request[0]['activity']['object'])->toBe($remote->remote_url)
            ->and($request[0]['activity']['to'])->toBe([$remote->remote_url])
            ->and($request[0]['activity']['instrument'])->toBe(StarterKitFederationService::id($kit))
            ->and($request[0]['inboxes'])->toBe([$remote->inbox_url])
            ->and(StarterKitFederationService::document($kit)['orderedItems'])->toBe([]);

        (new Inbox([], null, [
            'type' => 'Accept',
            'id' => $remote->remote_url.'#accepts/1',
            'actor' => $remote->remote_url,
            'object' => $item->activity_uri,
            'result' => 'https://elsewhere.example/stamps/1',
        ]))->handle();

        expect($item->fresh()->state)->toBe(StarterKitItem::STATE_PENDING);

        (new Inbox([], null, [
            'type' => 'Accept',
            'id' => $remote->remote_url.'#accepts/2',
            'actor' => $remote->remote_url,
            'object' => $item->activity_uri,
            'result' => $remote->remote_url.'/feature_authorizations/9',
        ]))->handle();

        $item->refresh();

        expect($item->state)->toBe(StarterKitItem::STATE_ACCEPTED)
            ->and($item->approval_uri)->toBe($remote->remote_url.'/feature_authorizations/9')
            ->and(skSent('Add', fn ($a) => ($a['object']['type'] ?? null) === 'FeaturedItem' && $a['object']['featureAuthorization'] === $item->approval_uri))->toHaveCount(1)
            ->and(StarterKitFederationService::document($kit)['orderedItems'][0]['featuredObject'])->toBe($remote->remote_url);
    });

    it('marks rejected requests and ignores answers from anyone else', function () {
        $owner = skUser();
        $remote = skRemote('kofi');
        $other = skRemote('mallory');
        $kit = skKit($owner, [$remote]);
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();

        (new Inbox([], null, ['type' => 'Reject', 'id' => $other->remote_url.'#r', 'actor' => $other->remote_url, 'object' => $item->activity_uri]))->handle();
        expect($item->fresh()->state)->toBe(StarterKitItem::STATE_PENDING);

        (new Inbox([], null, ['type' => 'Reject', 'id' => $remote->remote_url.'#r', 'actor' => $remote->remote_url, 'object' => ['id' => $item->activity_uri]]))->handle();
        expect($item->fresh()->state)->toBe(StarterKitItem::STATE_REJECTED);
    });

    it('drops a remote member when their server deletes the stamp', function () {
        $owner = skUser();
        $remote = skRemote('kofi');
        $kit = skKit($owner, [$remote]);
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();
        StarterKitService::answer($remote, $item->activity_uri, true, $remote->remote_url.'/feature_authorizations/9');

        (new Inbox([], null, [
            'type' => 'Delete',
            'id' => $remote->remote_url.'/feature_authorizations/9#delete',
            'actor' => $remote->remote_url,
            'object' => ['id' => $remote->remote_url.'/feature_authorizations/9', 'type' => 'FeatureAuthorization'],
        ]))->handle();

        expect($item->fresh()->state)->toBe(StarterKitItem::STATE_REVOKED)
            ->and(skSent('Remove', fn ($a) => $a['object'] === StarterKitFederationService::itemId($item)))->toHaveCount(1);
    });

    it('reads canFeature from remote actors', function () {
        $actor = [
            'id' => 'https://remote.example/users/kofi',
            'followers' => 'https://remote.example/users/kofi/followers',
            'following' => 'https://remote.example/users/kofi/following',
            'interactionPolicy' => ['canFeature' => [
                'automaticApproval' => ['https://remote.example/users/kofi/followers', 'https://example.org/lists/7'],
                'manualApproval' => 'https://www.w3.org/ns/activitystreams#Public',
            ]],
        ];

        expect(StarterKitConsentService::parseActor($actor))->toBe(['automatic' => ['followers', 'unsupported_policy'], 'manual' => ['public']])
            ->and(StarterKitConsentService::parseActor(['id' => 'https://remote.example/users/x']))->toBeNull();

        $owner = skUser();
        $remote = skRemote('kofi', ['automatic' => ['followers'], 'manual' => ['public']]);

        expect(StarterKitConsentService::decision($owner->profile, $remote))->toBe(StarterKitConsentService::MANUAL);
    });
});

describe('accounts stored before starter kits', function () {
    it('reads the policy of a remote account it never checked, once', function () {
        $owner = skUser();
        $kofi = skRemote('kofi', null);
        $refresher = skFakeRefresher(['automatic' => ['public'], 'manual' => []]);

        Passport::actingAs($owner, ['read']);

        $row = $this->getJson('/api/v1.2/starter-kits/people?q=kofi')->assertOk()->json('data.0');

        expect($row['account']['id'])->toBe((string) $kofi->id)
            ->and($row['decision'])->toBe('automatic')
            ->and($refresher->fetched)->toBe([$kofi->id]);

        $this->getJson('/api/v1.2/starter-kits/people?q=kofi')->assertOk()->assertJsonPath('data.0.decision', 'automatic');

        expect($refresher->fetched)->toBe([$kofi->id]);
    });

    it('waits before checking a server without starter kits again', function () {
        $owner = skUser();
        $kofi = skRemote('kofi', null);
        $refresher = skFakeRefresher(null);

        Passport::actingAs($owner, ['read']);

        $this->getJson('/api/v1.2/starter-kits/people?q=kofi')->assertOk()->assertJsonPath('data.0.decision', 'missing');

        $later = skFakeRefresher(['automatic' => ['public'], 'manual' => []]);

        $this->getJson('/api/v1.2/starter-kits/people?q=kofi')->assertOk()->assertJsonPath('data.0.decision', 'missing');

        expect($refresher->fetched)->toBe([$kofi->id])
            ->and($later->fetched)->toBe([]);
    });

    it('checks the account before adding it through the Mastodon API', function () {
        $owner = skUser();
        $kit = skKit($owner, [skUser()]);
        $kofi = skRemote('kofi', null);
        $refresher = skFakeRefresher(['automatic' => ['public'], 'manual' => []]);

        Passport::actingAs($owner, ['read', 'write']);

        $this->postJson('/api/v1/collections/'.$kit->id.'/items', ['account_id' => (string) $kofi->id])
            ->assertOk()
            ->assertJsonPath('collection_item.state', 'pending')
            ->assertJsonPath('collection_item.account_id', (string) $kofi->id);

        expect($refresher->fetched)->toBe([$kofi->id])
            ->and(skSent('FeatureRequest'))->not->toBeEmpty();
    });

    it('queues the check when an app looks the account up', function () {
        Queue::fake();
        $viewer = skUser();
        $kofi = skRemote('kofi', null);

        Passport::actingAs($viewer, ['read']);

        $this->getJson('/api/v1/accounts/'.$kofi->id)->assertOk()->assertJsonPath('feature_approval.current_user', 'missing');

        Queue::assertPushed(RefreshRemoteProfile::class, fn (RefreshRemoteProfile $job) => $job->profileId === (int) $kofi->id && $job->force);
    });
});

describe('documents', function () {
    it('serves the kit, its items and stamps for local members', function () {
        $owner = skUser();
        $member = skUser();
        $kit = skKit($owner, [$member], ['tag_name' => 'film', 'language' => 'en', 'description' => 'Real film']);
        $item = StarterKitItem::query()->where('starter_kit_id', $kit->id)->firstOrFail();
        $headers = ['Accept' => 'application/activity+json'];

        $doc = $this->get('/kits/'.$kit->id, $headers)->assertOk()->json();
        $stamp = FeatureAuthorization::query()->findOrFail($item->feature_authorization_id);

        expect($doc['type'])->toBe('FeaturedCollection')
            ->and($doc['summary'])->toBe('Real film')
            ->and($doc['attributedTo'])->toBe($owner->profile->permalink())
            ->and($doc['topic']['name'])->toBe('#film')
            ->and($doc['summaryMap']['en'])->toBe('Real film')
            ->and($doc['orderedItems'][0]['featureAuthorization'])->toBe($stamp->permalink());

        $stampDoc = $this->get(parse_url($stamp->permalink(), PHP_URL_PATH), $headers)->assertOk()->json();

        expect($stampDoc['interactingObject'])->toBe(StarterKitFederationService::id($kit))
            ->and($stampDoc['interactionTarget'])->toBe($member->profile->permalink())
            ->and($this->get('/kits/'.$kit->id.'/items/'.$item->id, $headers)->assertOk()->json('featuredObject'))->toBe($member->profile->permalink());
    });

    it('lists public kits on the actor', function () {
        $owner = skUser();
        $listed = skKit($owner);
        skKit($owner, [], ['name' => 'Quiet', 'discoverable' => false]);
        $headers = ['Accept' => 'application/activity+json'];

        $actor = $this->get('/users/'.$owner->profile->username, $headers)->assertOk()->json();
        expect($actor['featuredCollections'])->toBe($owner->profile->permalink('/featured_collections'));

        $index = $this->get('/users/'.$owner->profile->username.'/featured_collections', $headers)->assertOk()->json();
        $page = $this->get('/users/'.$owner->profile->username.'/featured_collections?page=1', $headers)->assertOk()->json();

        expect($index['totalItems'])->toBe(1)
            ->and(collect($page['items'])->pluck('id')->all())->toBe([StarterKitFederationService::id($listed)]);
        $this->get('/users/'.$owner->profile->username.'/featured_collections?page=0', $headers)->assertNotFound();
    });
});

describe('blocks and notifications', function () {
    it('removes a member when the curator blocks them, and revokes when the member blocks the curator', function () {
        $owner = skUser();
        $a = skUser();
        $b = skUser();
        $kit = skKit($owner, [$a, $b]);

        UserFilter::create(['user_id' => $owner->profile_id, 'filterable_id' => $a->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);
        UserFilter::create(['user_id' => $b->profile_id, 'filterable_id' => $owner->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);

        expect(StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $a->profile_id)->exists())->toBeFalse()
            ->and(StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('profile_id', $b->profile_id)->value('state'))->toBe(StarterKitItem::STATE_REVOKED);
    });

    it('shows the notification to the member and respects the setting', function () {
        $owner = skUser();
        $member = skUser();
        $quiet = skUser();
        skKit($owner, [$member]);

        Passport::actingAs($member, ['read']);
        $entry = collect($this->getJson('/api/v1/notifications?_pe=1')->json())->firstWhere('type', 'starter_kit');

        expect($entry['starter_kit']['name'])->toBe('Film shooters')
            ->and($entry['starter_kit']['faces'][0]['id'])->toBe((string) $member->profile_id)
            ->and(collect($this->getJson('/api/v1/notifications')->json())->pluck('type')->all())->not->toContain('starter_kit');

        Passport::actingAs($quiet, ['read', 'write']);
        $this->putJson('/api/v1.2/settings/notifications', ['notify_starter_kits' => false])->assertOk()->assertJsonPath('notify_starter_kits', false);
        skKit($owner, [$quiet], ['name' => 'Second']);

        expect(Notification::query()->where('profile_id', $quiet->profile_id)->where('action', 'starter_kit')->count())->toBe(0);
    });
});

describe('web UI endpoints', function () {
    it('shows members with their follow state and follows everyone at once', function () {
        $owner = skUser();
        $viewer = skUser();
        $a = skUser();
        $b = skUser();
        $locked = skUser();
        $locked->profile->update(['is_private' => true]);
        $kit = skKit($owner, [$a, $b, $locked]);
        Follower::create(['profile_id' => $viewer->profile_id, 'following_id' => $a->profile_id]);

        Passport::actingAs($viewer, ['read', 'write', 'follow']);

        $show = $this->getJson('/api/v1.2/starter-kits/'.$kit->id)->assertOk();

        expect($show->json('follow_all_count'))->toBe(2)
            ->and($show->json('is_owner'))->toBeFalse()
            ->and(collect($show->json('members'))->pluck('following')->all())->toBe([true, false, false]);

        $res = $this->postJson('/api/v1.2/starter-kits/'.$kit->id.'/follow-all')->assertOk();

        expect($res->json('followed'))->toBe([(string) $b->profile_id])
            ->and($res->json('requested'))->toBe([(string) $locked->profile_id])
            ->and(Follower::query()->where('profile_id', $viewer->profile_id)->where('following_id', $b->profile_id)->exists())->toBeTrue()
            ->and(FollowRequest::query()->where('follower_id', $viewer->profile_id)->where('following_id', $locked->profile_id)->exists())->toBeTrue();

        $this->postJson('/api/v1.2/starter-kits/'.$kit->id.'/unfollow', ['account_ids' => [$b->profile_id, $locked->profile_id]])->assertOk();

        expect(Follower::query()->where('profile_id', $viewer->profile_id)->where('following_id', $b->profile_id)->exists())->toBeFalse()
            ->and(FollowRequest::query()->where('follower_id', $viewer->profile_id)->where('following_id', $locked->profile_id)->exists())->toBeFalse()
            ->and(Follower::query()->where('profile_id', $viewer->profile_id)->where('following_id', $a->profile_id)->exists())->toBeTrue();
    });

    it('searches people with whether they can be added', function () {
        $owner = skUser();
        $open = skUser();
        $closed = skUser('nobody');
        $open->profile->update(['username' => 'filmfan']);
        $closed->profile->update(['username' => 'filmfriend']);
        $kit = skKit($owner, [$open]);

        Passport::actingAs($owner, ['read']);

        $rows = collect($this->getJson('/api/v1.2/starter-kits/people?q=film&kit_id='.$kit->id)->assertOk()->json('data'))->keyBy('account.id');

        expect($rows[(string) $open->profile_id]['decision'])->toBe('automatic')
            ->and($rows[(string) $open->profile_id]['item']['state'])->toBe('accepted')
            ->and($rows[(string) $closed->profile_id]['decision'])->toBe('denied');
    });

    it('lists kits on a profile with faces, covers and the chosen style', function () {
        $owner = skUser();
        $member = skUser();
        skKit($owner, [$member]);

        $res = $this->getJson('/api/v1.2/accounts/'.$owner->profile_id.'/starter-kits')->assertOk();

        expect($res->json('meta.kit_style'))->toBe('covers')
            ->and($res->json('data.0.faces.0.id'))->toBe((string) $member->profile_id)
            ->and($res->json('data.0.covers'))->toBe([])
            ->and($res->json('meta.max_items'))->toBe(25)
            ->and($res->json('meta.can_create'))->toBeFalse();
    });

    it('counts kits on the profile page, leaving unlisted ones to the owner', function () {
        config(['instance.restricted.enabled' => false]);
        $owner = skUser();
        $member = skUser();
        skKit($owner, [$member]);
        skKit($owner, [$member], ['name' => 'Hidden', 'discoverable' => false]);

        $this->getJson('/api/v1.2/profiles/'.$owner->username)->assertOk()->assertJsonPath('starter_kits_count', 1);

        Passport::actingAs($owner, ['read']);

        $this->getJson('/api/v1.2/profiles/'.$owner->username)->assertOk()->assertJsonPath('starter_kits_count', 2);
    });

    it('hides the kit count from people the owner blocks', function () {
        config(['instance.restricted.enabled' => false]);
        $owner = skUser();
        $member = skUser();
        $blocked = skUser();
        skKit($owner, [$member]);
        UserFilter::create(['user_id' => $owner->profile_id, 'filterable_id' => $blocked->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);

        Passport::actingAs($blocked, ['read']);

        $this->getJson('/api/v1.2/profiles/'.$owner->username)->assertOk()->assertJsonPath('starter_kits_count', 0);
    });

    it('tells the editor how many people a kit can hold', function () {
        $owner = skUser();
        $member = skUser();
        $kit = skKit($owner, [$member]);

        Passport::actingAs($owner, ['read']);

        $this->getJson('/api/v1.2/starter-kits/'.$kit->id)->assertOk()->assertJsonPath('max_items', 25);
        $this->getJson('/api/v1.2/accounts/'.$owner->profile_id.'/starter-kits')->assertOk()
            ->assertJsonPath('meta.can_create', true)
            ->assertJsonPath('meta.max_items', 25);
    });
});
