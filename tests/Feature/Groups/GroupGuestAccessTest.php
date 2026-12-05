<?php

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\User;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config([
        'instance.enable_cc' => false,
        'groups.enabled' => true,
        'instance.restricted.enabled' => false,
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function guestGroup(array $attributes = [], array $metadata = []): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Weekend Walks';
    $group->local = true;
    $group->is_private = $attributes['is_private'] ?? false;
    $group->local_only = $attributes['local_only'] ?? false;
    $group->discoverable = true;
    $group->metadata = $metadata ?: null;
    $group->save();

    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $owner->profile_id;
    $member->role = 'founder';
    $member->local_group = true;
    $member->local_profile = true;
    $member->join_request = false;
    $member->save();

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $owner->profile_id;
    $post->type = 'text';
    $post->caption = 'Fog sat in the valley until noon.';
    $post->visibility = 'public';
    $post->reply_count = 0;
    $post->save();

    GroupService::del($group->id);

    return [$owner, $group, $post];
}

it('shows public groups and their posts to visitors', function () {
    [, $group, $post] = guestGroup();

    $this->getJson("/api/v1.2/groups/{$group->id}")
        ->assertOk()
        ->assertJsonPath('name', 'Weekend Walks')
        ->assertJsonPath('self', null)
        ->assertJsonPath('members_preview', null);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.id', (string) $post->id);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}")->assertOk();
    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments")->assertOk();
    $this->getJson('/api/v1.2/groups/discover')->assertOk();
});

it('shows server only groups to visitors too', function () {
    [, $group] = guestGroup(['local_only' => true]);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")->assertOk();
});

it('gives visitors only the basics of private groups', function () {
    [, $group] = guestGroup(['is_private' => true]);

    $this->getJson("/api/v1.2/groups/{$group->id}")->assertOk()->assertJsonPath('membership', 'private');
    $this->getJson("/api/v1.2/groups/{$group->id}/posts")->assertForbidden();
    $this->getJson("/api/v1.2/groups/{$group->id}/members")->assertForbidden();
});

it('keeps logged in only groups away from visitors', function () {
    [, $group] = guestGroup([], ['signed_in_only' => true]);

    $this->getJson("/api/v1.2/groups/{$group->id}")->assertOk()->assertJsonPath('signed_in_only', true);
    $this->getJson("/api/v1.2/groups/{$group->id}/posts")->assertForbidden();

    $viewer = User::factory()->create();
    $viewer->refresh();
    Passport::actingAs($viewer, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")->assertOk();
});

it('never lists members for visitors and hides them when admins ask', function () {
    [$owner, $group] = guestGroup([], ['hide_members' => true]);

    $this->getJson("/api/v1.2/groups/{$group->id}/members")->assertForbidden();

    $viewer = User::factory()->create();
    $viewer->refresh();
    Passport::actingAs($viewer, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/members")->assertForbidden();
    $this->getJson("/api/v1.2/groups/{$group->id}")->assertOk()->assertJsonPath('members_preview', null);

    Passport::actingAs($owner, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/members")->assertOk();
});

it('lets admins save both settings', function () {
    [$owner, $group] = guestGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['signed_in_only' => true, 'hide_members' => true])
        ->assertOk()
        ->assertJsonPath('signed_in_only', true)
        ->assertJsonPath('members_hidden', true);
});

it('serves group pages to visitors', function () {
    [, $group, $post] = guestGroup();

    $this->get("/groups/{$group->id}")->assertOk()->assertSee('Weekend Walks', false);
    $this->get("/groups/{$group->id}/p/{$post->id}")->assertOk();
    $this->get('/groups')->assertOk();
    $this->get('/groups/feed')->assertRedirect('/login');
});
