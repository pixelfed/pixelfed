<?php

use App\Jobs\Federation\DeliverGroupActivity;
use App\Jobs\Federation\DeliverMemberActivity;
use App\Jobs\GroupsPipeline\RemoteGroupSyncPipeline;
use App\Jobs\GroupsPipeline\RemoveRemoteGroupPipeline;
use App\Models\ConfigCache;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\User;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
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
        'groups.federation_remote' => true,
        'groups.notifications.busy_level' => 'normal',
        'groups.notifications.milestones_enabled' => true,
        'federation.activitypub.enabled' => true,
    ]);

    Bus::fake([DeliverGroupActivity::class, DeliverMemberActivity::class, RemoteGroupSyncPipeline::class, RemoveRemoteGroupPipeline::class]);
});

afterEach(function () {
    Redis::flushdb();
});

function gaUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function gaJoin(Group $group, User $user, string $role = 'member'): void
{
    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $user->profile_id;
    $member->role = $role;
    $member->local_group = $group->local;
    $member->local_profile = true;
    $member->join_request = false;
    $member->approved_at = now();
    $member->save();
}

function gaLocal(string $name = 'Film Talk', array $extra = []): Group
{
    $owner = gaUser();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = $name;
    $group->local = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->discoverable = true;
    foreach ($extra as $key => $value) {
        $group->{$key} = $value;
    }
    $group->save();

    gaJoin($group, $owner, 'founder');
    GroupService::del($group->id);

    return $group->fresh();
}

function gaRemote(string $slug = 'film', string $domain = 'lemmy.example', ?string $software = 'lemmy', array $members = []): Group
{
    $actor = Profile::factory()->remote()->create([
        'username' => '@'.$slug.'@'.$domain,
        'domain' => $domain,
        'remote_url' => "https://{$domain}/c/{$slug}",
        'inbox_url' => "https://{$domain}/c/{$slug}/inbox",
        'last_fetched_at' => now(),
    ]);

    $group = new Group;
    $group->local = false;
    $group->remote_url = "https://{$domain}/c/{$slug}";
    $group->inbox_url = "https://{$domain}/c/{$slug}/inbox";
    $group->acct = "{$slug}@{$domain}";
    $group->domain = $domain;
    $group->actor_id = $actor->id;
    $group->name = ucfirst($slug);
    $group->activitypub = true;
    $group->discoverable = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->metadata = array_filter([
        'url' => "https://{$domain}/c/{$slug}",
        'software' => $software,
        'member_count' => 4200,
        'backfilled_at' => now()->toAtomString(),
    ]);
    $group->remote_fetched_at = now();
    $group->save();

    foreach ($members as $user) {
        gaJoin($group, $user);
    }

    GroupService::del($group->id);

    return $group->fresh();
}

function gaSettings(array $extra = []): array
{
    return [
        'enabled' => true,
        'federation' => true,
        'create_mode' => 'everyone',
        'create_max' => 10,
        'member_max' => 0,
        ...$extra,
    ];
}

function gaStored(string $key): ?string
{
    return ConfigCache::whereK($key)->value('v');
}

it('splits federation for groups here and groups elsewhere', function () {
    expect(GroupFederationService::local())->toBeTrue()
        ->and(GroupFederationService::remote())->toBeTrue();

    config(['groups.federation_remote' => false]);
    expect(GroupFederationService::local())->toBeTrue()
        ->and(GroupFederationService::remote())->toBeFalse()
        ->and(GroupFederationService::enabled())->toBeTrue();

    config(['groups.federation' => false, 'groups.federation_remote' => true]);
    expect(GroupFederationService::local())->toBeFalse()
        ->and(GroupFederationService::remote())->toBeTrue();

    config(['groups.federation' => true, 'federation.activitypub.enabled' => false]);
    expect(GroupFederationService::local())->toBeFalse()
        ->and(GroupFederationService::remote())->toBeFalse()
        ->and(GroupFederationService::enabled())->toBeFalse();
});

it('keeps groups elsewhere readable but frozen when joining them is off', function () {
    $user = gaUser();
    $remote = gaRemote(members: [$user]);
    $local = gaLocal();
    gaJoin($local, $user);

    config(['groups.federation_remote' => false]);

    expect(GroupService::paused($remote->id))->toBeTrue()
        ->and(GroupService::canPost($remote->id, $user->profile_id))->toBeFalse()
        ->and(GroupService::canComment($remote->id, $user->profile_id))->toBeFalse()
        ->and(GroupService::canLike($remote->id, $user->profile_id))->toBeFalse()
        ->and(GroupService::paused($local->id))->toBeFalse()
        ->and(GroupService::canPost($local->id, $user->profile_id))->toBeTrue();

    Passport::actingAs($user, ['read', 'write']);

    $remote->remote_fetched_at = now()->subDays(3);
    $remote->saveQuietly();

    $this->getJson("/api/v1.2/groups/{$remote->id}")->assertOk();
    $this->postJson("/api/v1.2/groups/{$remote->id}/posts", ['title' => 'Fog', 'content' => 'Three frames.'])->assertForbidden();

    Bus::assertNotDispatched(RemoteGroupSyncPipeline::class);
    Bus::assertNotDispatched(DeliverMemberActivity::class);
});

it('saves the new group settings', function () {
    config(['instance.enable_cc' => true]);
    actingAsAdminApi();

    $res = $this->putJson('/api/v1.2/admin/groups/settings', gaSettings([
        'federation_remote' => false,
        'private_software' => ['Lemmy:1.0', 'mbin', 'MBIN:2.0'],
        'busy_level' => 'fewer',
        'milestones' => false,
    ]))->assertOk();

    expect(gaStored('groups.private.software'))->toBe('lemmy:1.0,mbin')
        ->and(gaStored('groups.notifications.busy_level'))->toBe('fewer');

    $res->assertJsonPath('federation_remote', false)
        ->assertJsonPath('busy_level', 'fewer')
        ->assertJsonPath('milestones', false)
        ->assertJsonPath('private_software', ['lemmy:1.0', 'mbin']);

    expect(GroupPrivacyService::rules())->toBe(['lemmy' => '1.0', 'mbin' => null]);
});

it('refuses bad software names and busy levels', function () {
    actingAsAdminApi();

    $this->putJson('/api/v1.2/admin/groups/settings', gaSettings(['private_software' => ['lemmy 1.0']]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('private_software.0');

    $this->putJson('/api/v1.2/admin/groups/settings', gaSettings(['private_software' => array_fill(0, 21, 'lemmy')]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('private_software');

    $this->putJson('/api/v1.2/admin/groups/settings', gaSettings(['busy_level' => 'loud']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('busy_level');

    expect(gaStored('groups.private.software'))->toBeNull();
});

it('keeps older settings payloads working', function () {
    actingAsAdminApi();

    $this->putJson('/api/v1.2/admin/groups/settings', gaSettings())->assertOk();

    expect(gaStored('groups.federation_remote'))->toBeNull()
        ->and(gaStored('groups.private.software'))->toBeNull()
        ->and(gaStored('groups.notifications.busy_level'))->toBeNull();
});

it('lists groups here and groups elsewhere apart', function () {
    $local = gaLocal('Film Talk', ['slug' => 'filmtalk', 'activitypub' => true]);
    gaLocal('Locals', ['local_only' => true]);
    $lemmy = gaRemote('film', 'lemmy.example', 'lemmy', [gaUser(), gaUser()]);
    $piefed = gaRemote('astro', 'piefed.example', 'piefed', [gaUser()]);
    $other = gaRemote('club', 'groups.example', 'smithereen');
    $unknown = gaRemote('misc', 'odd.example', null);

    actingAsAdminApi();

    $res = $this->getJson('/api/v1.2/admin/groups')->assertOk();
    expect(collect($res->json('data'))->pluck('id')->all())->not->toContain((string) $lemmy->id)
        ->and($res->json('stats.remote'))->toBe(4)
        ->and($res->json('stats.remote_people'))->toBe(3)
        ->and($res->json('stats.total'))->toBe(2);

    $this->getJson('/api/v1.2/admin/groups?filter=federated')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $local->id)
        ->assertJsonPath('data.0.handle', 'filmtalk@'.config('pixelfed.domain.app'));

    $res = $this->getJson('/api/v1.2/admin/groups?scope=remote')->assertOk()->assertJsonCount(4, 'data');
    expect($res->json('data.0.id'))->toBe((string) $lemmy->id)
        ->and($res->json('data.0.remote.acct'))->toBe('film@lemmy.example')
        ->and($res->json('data.0.remote.host'))->toBe('lemmy.example')
        ->and($res->json('data.0.remote.software'))->toBe('Lemmy')
        ->and($res->json('data.0.remote.members_there'))->toBe(4200)
        ->and($res->json('data.0.members'))->toBe(2)
        ->and($res->json('data.0.founder'))->toBeNull();

    $this->getJson('/api/v1.2/admin/groups?scope=remote&filter=piefed')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $piefed->id);

    $ids = collect($this->getJson('/api/v1.2/admin/groups?scope=remote&filter=other')->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids)->toBe(collect([(string) $other->id, (string) $unknown->id])->sort()->values()->all());

    $this->getJson('/api/v1.2/admin/groups?scope=remote&q=piefed.example')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $piefed->id);

    $this->getJson('/api/v1.2/admin/groups?scope=remote&filter=federated')->assertStatus(422);
});

it('syncs a group from another server on demand', function () {
    $group = gaRemote();
    $local = gaLocal();
    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'sync'])->assertOk();

    expect($group->fresh()->remote_fetched_at)->toBeNull();
    Bus::assertDispatched(RemoteGroupSyncPipeline::class);

    $this->postJson("/api/v1.2/admin/groups/{$local->id}/action", ['action' => 'sync'])->assertStatus(422);

    config(['groups.federation_remote' => false]);
    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'sync'])->assertStatus(422);

    config(['groups.federation_remote' => true]);
    $group->status = 'suspended';
    $group->saveQuietly();
    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'sync'])->assertStatus(422);
});

it('removes a group from another server and hides it while that runs', function () {
    $group = gaRemote(members: [gaUser()]);
    $local = gaLocal();
    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/groups/{$local->id}/action", ['action' => 'remove'])->assertStatus(422);

    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'remove'])
        ->assertOk()
        ->assertJsonPath('status', 'removing');

    Bus::assertDispatched(RemoveRemoteGroupPipeline::class, fn ($job) => $job->groupId() === (int) $group->id);

    $this->getJson('/api/v1.2/admin/groups?scope=remote')->assertJsonCount(0, 'data');
    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'show'])->assertStatus(422);
});

it('leaves for everyone here, then deletes the group and what came with it', function () {
    $first = gaUser();
    $second = gaUser();
    $group = gaRemote(members: [$first, $second]);
    $author = Profile::query()->findOrFail($group->actor_id);

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $author->id;
    $post->type = 'text';
    $post->caption = 'Ektachrome is back.';
    $post->visibility = 'public';
    $post->remote_url = 'https://lemmy.example/post/1';
    $post->save();

    $notice = new Notification;
    $notice->profile_id = $first->profile_id;
    $notice->actor_id = $author->id;
    $notice->action = 'group:milestone';
    $notice->item_id = $group->id;
    $notice->item_type = Group::class;
    $notice->save();

    (new RemoveRemoteGroupPipeline((int) $group->id, (int) $first->profile_id))->handle();

    Bus::assertDispatchedTimes(DeliverMemberActivity::class, 2);
    Bus::assertDispatched(DeliverMemberActivity::class, fn ($job) => $job->activity()['type'] === 'Undo'
        && $job->activity()['object']['type'] === 'Follow'
        && $job->inboxes() === ['https://lemmy.example/c/film/inbox']);

    expect(Group::withTrashed()->find($group->id))->toBeNull()
        ->and(GroupMember::query()->where('group_id', $group->id)->count())->toBe(0)
        ->and(GroupPost::query()->where('group_id', $group->id)->count())->toBe(0)
        ->and(Notification::query()->find($notice->id))->toBeNull();
});

it('does not send leaves while joining groups elsewhere is off', function () {
    $group = gaRemote(members: [gaUser()]);
    config(['groups.federation_remote' => false]);

    (new RemoveRemoteGroupPipeline((int) $group->id, 1))->handle();

    Bus::assertNotDispatched(DeliverMemberActivity::class);
    expect(Group::withTrashed()->find($group->id))->toBeNull();
});

it('scales busy alerts with the busy setting', function () {
    $normal = GroupNotificationService::busyThresholds(100);

    config(['groups.notifications.busy_level' => 'fewer']);
    $fewer = GroupNotificationService::busyThresholds(100);

    config(['groups.notifications.busy_level' => 'more']);
    $more = GroupNotificationService::busyThresholds(100);

    config(['groups.notifications.busy_level' => 'unknown']);
    $fallback = GroupNotificationService::busyThresholds(100);

    expect($fewer['comments'])->toBe($normal['comments'] * 2)
        ->and($fewer['likes'])->toBe($normal['likes'] * 2)
        ->and($more['comments'])->toBe((int) ceil($normal['comments'] / 2))
        ->and($more['likes'])->toBe((int) ceil($normal['likes'] / 2))
        ->and($more['minutes'])->toBe($normal['minutes'])
        ->and($fallback)->toBe($normal);
});

it('skips member milestones when they are turned off', function () {
    config(['groups.notifications.milestones' => [3]]);
    $group = gaLocal();
    $founder = GroupMember::query()->where('group_id', $group->id)->value('profile_id');

    config(['groups.notifications.milestones_enabled' => false]);
    gaJoin($group, gaUser());
    gaJoin($group, gaUser());

    expect(Notification::query()->where('profile_id', $founder)->where('action', 'group:milestone')->count())->toBe(0);

    config(['groups.notifications.milestones' => [4], 'groups.notifications.milestones_enabled' => true]);
    gaJoin($group, gaUser());

    expect(Notification::query()->where('profile_id', $founder)->where('action', 'group:milestone')->count())->toBe(1);
});
