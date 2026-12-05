<?php

use App\Models\Group;
use App\Models\GroupMember;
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

function layoutGroup(): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Darkroom Notes';
    $group->local = true;
    $group->is_private = false;
    $group->discoverable = true;
    $group->save();

    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $owner->profile_id;
    $member->role = 'founder';
    $member->local_group = true;
    $member->local_profile = true;
    $member->join_request = false;
    $member->save();

    GroupService::del($group->id);

    return [$owner, $group];
}

it('defaults to the photo strip', function () {
    [, $group] = layoutGroup();

    $this->getJson("/api/v1.2/groups/{$group->id}")->assertOk()->assertJsonPath('media_layout', 'strip');
});

it('lets admins pick another layout', function () {
    [$owner, $group] = layoutGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['media_layout' => 'carousel'])
        ->assertOk()
        ->assertJsonPath('media_layout', 'carousel');

    $this->getJson("/api/v1.2/groups/{$group->id}")->assertOk()->assertJsonPath('media_layout', 'carousel');
    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['media_layout' => 'gallery'])->assertUnprocessable();
});

it('only lets admins change the layout', function () {
    [, $group] = layoutGroup();
    $member = User::factory()->create();
    $member->refresh();
    Passport::actingAs($member, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/settings", ['media_layout' => 'collage'])->assertForbidden();
});
