<?php

use App\Federation\Handlers\GroupInboxHandler;
use App\Jobs\Federation\DeliverGroupActivity;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Models\User;
use App\Rules\ValidUsername;
use App\Services\GroupService;
use App\Services\Groups\GroupHandleService;
use App\Services\Groups\GroupPrivacyService;
use App\Util\ActivityPub\KeyPair;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config([
        'instance.enable_cc' => false,
        'instance.restricted.enabled' => false,
        'groups.enabled' => true,
        'groups.federation' => true,
        'federation.activitypub.enabled' => true,
    ]);

    static $pair = null;
    $pair ??= KeyPair::create();
    KeyPair::generateUsing(fn () => $pair);

    Bus::fake([DeliverGroupActivity::class]);
});

afterEach(function () {
    KeyPair::generateUsing(null);
    Redis::flushdb();
});

function fedGroup(array $attributes = []): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = $attributes['name'] ?? 'Film Shooters';
    $group->slug = $attributes['slug'] ?? 'film_shooters';
    $group->local = true;
    $group->is_private = $attributes['is_private'] ?? false;
    $group->local_only = $attributes['local_only'] ?? false;
    $group->activitypub = $attributes['activitypub'] ?? true;
    $group->discoverable = true;
    $group->save();

    fedMember($group, $owner->profile_id, 'founder');
    GroupService::del($group->id);

    return [$owner, $group->fresh()];
}

function fedMember(Group $group, int|string $profileId, string $role = 'member', bool $local = true): GroupMember
{
    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $profileId;
    $member->role = $role;
    $member->local_group = 1;
    $member->local_profile = (int) $local;
    $member->join_request = 0;
    $member->approved_at = now();
    $member->save();

    return $member;
}

function fedRemote(string $name = 'alice', string $domain = 'lemmy.example'): Profile
{
    return Profile::factory()->remote()->create([
        'username' => $name.'@'.$domain,
        'domain' => $domain,
        'remote_url' => "https://{$domain}/u/{$name}",
        'inbox_url' => "https://{$domain}/u/{$name}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'last_fetched_at' => now(),
    ]);
}

function fedFollow(Group $group, Profile $actor, string $type = 'Follow', string $id = 'https://lemmy.example/activities/follow/1'): array
{
    return [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $id,
        'type' => $type,
        'actor' => $actor->remote_url,
        'object' => url('/groups/'.$group->id),
    ];
}

function fedDelivered(string $type): array
{
    $jobs = [];

    Bus::assertDispatched(DeliverGroupActivity::class, function (DeliverGroupActivity $job) use ($type, &$jobs) {
        if (($job->activity()['type'] ?? null) === $type) {
            $jobs[] = $job;
        }

        return true;
    });

    return $jobs;
}

function fedAp(): array
{
    return ['Accept' => 'application/activity+json'];
}

it('serves a group actor that Lemmy and others can follow', function () {
    [$owner, $group] = fedGroup();
    $id = url('/groups/'.$group->id);

    $this->get('/groups/'.$group->id, fedAp())
        ->assertOk()
        ->assertHeader('Content-Type', 'application/activity+json')
        ->assertJsonPath('id', $id)
        ->assertJsonPath('type', 'Group')
        ->assertJsonPath('preferredUsername', 'film_shooters')
        ->assertJsonPath('name', 'Film Shooters')
        ->assertJsonPath('inbox', $id.'/inbox')
        ->assertJsonPath('followers', $id.'/followers')
        ->assertJsonPath('moderators', $id.'/moderators')
        ->assertJsonPath('attributedTo', $id.'/moderators')
        ->assertJsonPath('manuallyApprovesFollowers', false)
        ->assertJsonPath('postingRestrictedToMods', false)
        ->assertJsonPath('publicKey.id', $id.'#main-key')
        ->assertJsonPath('publicKey.owner', $id);

    expect($group->fresh()->private_key)->not->toBeNull();
});

it('asks for approval on private groups', function () {
    [, $group] = fedGroup(['is_private' => true, 'slug' => 'darkroom']);

    $this->get('/groups/'.$group->id, fedAp())
        ->assertOk()
        ->assertJsonPath('manuallyApprovesFollowers', true);
});

it('keeps server-only and opted out groups off the network', function () {
    [, $local] = fedGroup(['local_only' => true, 'slug' => 'locals']);
    [, $off] = fedGroup(['activitypub' => false, 'slug' => 'quiet_room']);

    $this->get('/groups/'.$local->id, fedAp())->assertNotFound();
    $this->get('/groups/'.$off->id, fedAp())->assertNotFound();
    $this->get('/.well-known/webfinger?resource=acct:quiet_room@'.config('pixelfed.domain.app'))->assertStatus(400);
});

it('still serves the web page to browsers', function () {
    [$owner, $group] = fedGroup();

    $this->actingAs($owner)->get('/groups/'.$group->id)->assertOk()->assertViewIs('webui');
});

it('finds groups by handle with or without the bang', function (string $resource) {
    [, $group] = fedGroup();

    $this->get('/.well-known/webfinger?resource='.urlencode($resource))
        ->assertOk()
        ->assertJsonPath('subject', 'acct:film_shooters@'.config('pixelfed.domain.app'))
        ->assertJsonPath('links.1.rel', 'self')
        ->assertJsonPath('links.1.href', url('/groups/'.$group->id))
        ->assertJsonFragment(['https://www.w3.org/ns/activitystreams#type' => 'Group']);
})->with([
    'acct' => fn () => 'acct:film_shooters@'.config('pixelfed.domain.app'),
    'bang' => fn () => 'acct:!film_shooters@'.config('pixelfed.domain.app'),
]);

it('shares one namespace between usernames and group handles', function () {
    User::factory()->create(['username' => 'stella_lens']);
    fedGroup();

    expect(GroupHandleService::problem('stella_lens'))->toBe('That handle is taken.');
    expect(GroupHandleService::problem('a!'))->toBe('Use 3 to 30 lowercase letters, numbers or underscores.');

    $failed = false;
    (new ValidUsername)->validate('username', 'film_shooters', function () use (&$failed) {
        $failed = true;
    });

    expect($failed)->toBeTrue();
});

it('creates groups with a handle, generated from the name when left out', function () {
    $user = User::factory()->create(['username' => 'stella_lens']);
    $user->refresh();
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson('/api/v1.2/groups', ['name' => 'Night Owls', 'membership' => 'public'])
        ->assertCreated()
        ->assertJsonPath('handle', 'night_owls')
        ->assertJsonPath('federated', true)
        ->assertJsonPath('acct', 'night_owls@'.config('pixelfed.domain.app'));

    $this->postJson('/api/v1.2/groups', ['name' => 'Taken', 'membership' => 'public', 'handle' => 'stella_lens'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('handle');

    $this->postJson('/api/v1.2/groups', ['name' => 'Locals', 'membership' => 'local'])
        ->assertCreated()
        ->assertJsonPath('federated', false)
        ->assertJsonPath('acct', null);
});

it('locks the handle once someone elsewhere has joined', function () {
    [$owner, $group] = fedGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['handle' => 'film_club'])
        ->assertOk()
        ->assertJsonPath('handle', 'film_club');

    fedMember($group, fedRemote()->id, 'member', false);

    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['handle' => 'film_people'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('handle');

    $this->getJson("/api/v1.2/groups/{$group->id}/admin")
        ->assertOk()
        ->assertJsonPath('handle_locked', true)
        ->assertJsonPath('remote_members', 1);
});

it('lists founders, admins and moderators as group moderators', function () {
    [$owner, $group] = fedGroup();
    $mod = User::factory()->create();
    $mod->refresh();
    $member = User::factory()->create();
    $member->refresh();
    fedMember($group, $mod->profile_id, 'moderator');
    fedMember($group, $member->profile_id);

    $this->get('/groups/'.$group->id.'/moderators', fedAp())
        ->assertOk()
        ->assertJsonPath('totalItems', 2)
        ->assertJsonPath('orderedItems', [$owner->profile->permalink(), $mod->profile->permalink()]);
});

it('lets people on other servers join with a Follow and accepts it', function () {
    [, $group] = fedGroup();
    $alice = fedRemote();
    $follow = fedFollow($group, $alice);

    expect(GroupInboxHandler::claims($follow))->toBeTrue();

    GroupInboxHandler::handle($follow);

    $member = GroupMember::whereGroupId($group->id)->whereProfileId($alice->id)->first();
    expect($member)->not->toBeNull();
    expect((bool) $member->local_profile)->toBeFalse();
    expect((bool) $member->join_request)->toBeFalse();
    expect($member->activity_id)->toBe($follow['id']);

    [$job] = fedDelivered('Accept');
    expect($job->inboxes())->toBe([$alice->inbox_url]);
    expect($job->activity()['actor'])->toBe(url('/groups/'.$group->id));
    expect($job->activity()['object']['id'])->toBe($follow['id']);
});

it('accepts Smithereen style Join and Leave', function () {
    [, $group] = fedGroup();
    $bob = fedRemote('bob', 'smithereen.example');

    GroupInboxHandler::handle(fedFollow($group, $bob, 'Join', 'https://smithereen.example/join/1'));
    expect(GroupMember::whereGroupId($group->id)->whereProfileId($bob->id)->exists())->toBeTrue();

    GroupInboxHandler::handle(fedFollow($group, $bob, 'Leave', 'https://smithereen.example/leave/1'));
    expect(GroupMember::whereGroupId($group->id)->whereProfileId($bob->id)->exists())->toBeFalse();
});

it('holds follows to private groups until an admin approves', function () {
    [$owner, $group] = fedGroup(['is_private' => true, 'slug' => 'darkroom']);
    $alice = fedRemote();
    Cache::put(GroupPrivacyService::SOFTWARE_KEY.'lemmy.example', ['name' => 'lemmy', 'version' => '1.0.0'], 3600);

    GroupInboxHandler::handle(fedFollow($group, $alice));

    $member = GroupMember::whereGroupId($group->id)->whereProfileId($alice->id)->first();
    expect((bool) $member->join_request)->toBeTrue();
    Bus::assertNotDispatched(DeliverGroupActivity::class);

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/requests/{$alice->id}", ['action' => 'approve'])->assertOk();

    [$job] = fedDelivered('Accept');
    expect($job->activity()['object']['id'])->toBe('https://lemmy.example/activities/follow/1');
});

it('rejects follows from blocked accounts', function () {
    [, $group] = fedGroup();
    $alice = fedRemote();

    $block = new GroupBlock;
    $block->group_id = $group->id;
    $block->profile_id = $alice->id;
    $block->is_user = true;
    $block->save();

    GroupInboxHandler::handle(fedFollow($group, $alice));

    expect(GroupMember::whereGroupId($group->id)->whereProfileId($alice->id)->exists())->toBeFalse();
    expect(fedDelivered('Reject'))->toHaveCount(1);
});

it('lets people elsewhere leave with an Undo', function () {
    [, $group] = fedGroup();
    $alice = fedRemote();
    $follow = fedFollow($group, $alice);
    GroupInboxHandler::handle($follow);

    $undo = [
        'id' => 'https://lemmy.example/activities/undo/1',
        'type' => 'Undo',
        'actor' => $alice->remote_url,
        'object' => $follow['id'],
    ];

    expect(GroupInboxHandler::claims($undo))->toBeTrue();
    GroupInboxHandler::handle($undo);

    expect(GroupMember::whereGroupId($group->id)->whereProfileId($alice->id)->exists())->toBeFalse();
});

it('leaves follows of people alone', function () {
    $user = User::factory()->create();
    $user->refresh();

    expect(GroupInboxHandler::claims([
        'id' => 'https://lemmy.example/activities/follow/2',
        'type' => 'Follow',
        'actor' => 'https://lemmy.example/u/alice',
        'object' => $user->profile->permalink(),
    ]))->toBeFalse();
});

it('announces posts by local members to members elsewhere', function () {
    [$owner, $group] = fedGroup();
    $alice = fedRemote();
    fedMember($group, $alice->id, 'member', false);

    Passport::actingAs($owner, ['read', 'write']);
    $res = $this->post("/api/v1.2/groups/{$group->id}/posts", ['content' => "Golden hour on Portra\nShot at the lake"], ['Accept' => 'application/json'])
        ->assertCreated();

    [$job] = fedDelivered('Announce');
    $announce = $job->activity();
    $create = $announce['object'];

    expect($job->inboxes())->toBe(['https://lemmy.example/inbox']);
    expect($announce['actor'])->toBe(url('/groups/'.$group->id));
    expect($create['type'])->toBe('Create');
    expect($create['actor'])->toBe($owner->profile->permalink());
    expect($create['object']['type'])->toBe('Page');
    expect($create['object']['name'])->toBe('Golden hour on Portra');
    expect($create['object']['audience'])->toBe(url('/groups/'.$group->id));
    expect($create['object']['id'])->toBe(url('/groups/'.$group->id.'/p/'.$res->json('id')));
});

it('sends private group posts only to servers that keep them private', function () {
    [$owner, $group] = fedGroup(['is_private' => true, 'slug' => 'darkroom']);
    Cache::put(GroupPrivacyService::SOFTWARE_KEY.'lemmy.example', ['name' => 'lemmy', 'version' => '1.0.0'], 3600);
    Cache::put(GroupPrivacyService::SOFTWARE_KEY.'mastodon.example', ['name' => 'mastodon', 'version' => '4.3.0'], 3600);
    fedMember($group, fedRemote()->id, 'member', false);
    fedMember($group, fedRemote('tomas', 'mastodon.example')->id, 'member', false);

    Passport::actingAs($owner, ['read', 'write']);
    $this->post("/api/v1.2/groups/{$group->id}/posts", ['content' => 'Members only'], ['Accept' => 'application/json'])->assertCreated();

    [$job] = fedDelivered('Announce');
    expect($job->inboxes())->toBe(['https://lemmy.example/inbox']);
    expect($job->activity()['to'])->toBe([url("/groups/{$group->id}/followers")]);
    expect($job->activity()['object']['object']['to'])->not->toContain('https://www.w3.org/ns/activitystreams#Public');
});

it('serves posts and the outbox as ActivityPub', function () {
    [$owner, $group] = fedGroup();

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $owner->profile_id;
    $post->type = 'text';
    $post->caption = 'Fog sat in the valley until noon.';
    $post->visibility = 'public';
    $post->save();

    $this->get("/groups/{$group->id}/p/{$post->id}", fedAp())
        ->assertOk()
        ->assertJsonPath('type', 'Page')
        ->assertJsonPath('name', 'Fog sat in the valley until noon.')
        ->assertJsonPath('attributedTo', $owner->profile->permalink());

    $this->get("/groups/{$group->id}/outbox", fedAp())
        ->assertOk()
        ->assertJsonPath('totalItems', 1)
        ->assertJsonPath('orderedItems.0.type', 'Announce')
        ->assertJsonPath('orderedItems.0.object.object.id', url("/groups/{$group->id}/p/{$post->id}"));
});
