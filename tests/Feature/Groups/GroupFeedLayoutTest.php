<?php

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Groups\GroupFeedLayoutService;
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
        'pixelfed.cloud_storage' => false,
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function gflUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function gflGroup(User $member, string $name): Group
{
    $owner = gflUser();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = $name;
    $group->local = true;
    $group->is_private = false;
    $group->save();

    foreach ([[$owner, 'founder'], [$member, 'member']] as [$user, $role]) {
        $row = new GroupMember;
        $row->group_id = $group->id;
        $row->profile_id = $user->profile_id;
        $row->role = $role;
        $row->local_group = true;
        $row->local_profile = true;
        $row->join_request = false;
        $row->save();
    }

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $owner->profile_id;
    $post->type = 'text';
    $post->caption = 'Hello from '.$name;
    $post->visibility = 'public';
    $post->reply_count = 0;
    $post->save();

    GroupService::del($group->id);

    return $group;
}

it('starts on Column and saves the layout someone picks', function () {
    $user = gflUser();
    Passport::actingAs($user, ['read', 'write']);

    $this->getJson('/api/v1.2/groups/feed/layout')->assertOk()->assertExactJson(['layout' => 'column']);

    $this->putJson('/api/v1.2/groups/feed/layout', ['layout' => 'compact'])->assertOk()->assertExactJson(['layout' => 'compact']);

    $this->getJson('/api/v1.2/groups/feed/layout')->assertOk()->assertExactJson(['layout' => 'compact']);
    expect(UserSetting::query()->where('user_id', $user->id)->first()->other[GroupFeedLayoutService::SETTING])->toBe('compact');
});

it('accepts every layout and refuses anything else', function () {
    $user = gflUser();
    Passport::actingAs($user, ['read', 'write']);

    foreach (GroupFeedLayoutService::LAYOUTS as $layout) {
        $this->putJson('/api/v1.2/groups/feed/layout', ['layout' => $layout])->assertOk()->assertJsonPath('layout', $layout);
    }

    $this->putJson('/api/v1.2/groups/feed/layout', ['layout' => 'magazine'])->assertUnprocessable();
    $this->putJson('/api/v1.2/groups/feed/layout', [])->assertUnprocessable();
    $this->getJson('/api/v1.2/groups/feed/layout')->assertJsonPath('layout', 'cards');
});

it('keeps the other saved settings', function () {
    $user = gflUser();
    $settings = UserSetting::query()->firstOrCreate(['user_id' => $user->id]);
    $settings->other = ['notify_story_shares' => false];
    $settings->save();

    Passport::actingAs($user, ['read', 'write']);
    $this->putJson('/api/v1.2/groups/feed/layout', ['layout' => 'sidebar'])->assertOk();

    $other = UserSetting::query()->where('user_id', $user->id)->first()->other;
    expect($other['notify_story_shares'])->toBeFalse();
    expect($other[GroupFeedLayoutService::SETTING])->toBe('sidebar');
});

it('falls back to Column when the saved value is unknown', function () {
    $user = gflUser();
    $settings = UserSetting::query()->firstOrCreate(['user_id' => $user->id]);
    $settings->other = [GroupFeedLayoutService::SETTING => 'magazine'];
    $settings->save();

    expect(GroupFeedLayoutService::get((int) $user->id))->toBe('column');
});

it('needs a write scope to save and a sign in to read', function () {
    $user = gflUser();

    expect($this->getJson('/api/v1.2/groups/feed/layout')->status())->toBeIn([401, 403]);

    Passport::actingAs($user, ['read']);
    $this->putJson('/api/v1.2/groups/feed/layout', ['layout' => 'cards'])->assertForbidden();
    expect(GroupFeedLayoutService::get((int) $user->id))->toBe('column');
});

it('filters the feed to one of your groups', function () {
    $user = gflUser();
    $film = gflGroup($user, 'Film Talk');
    $night = gflGroup($user, 'Night Sky');

    Passport::actingAs($user, ['read']);

    $all = $this->getJson('/api/v1.2/groups/feed')->assertOk()->json('data');
    expect(collect($all)->pluck('group_id')->map(fn ($id) => (string) $id)->unique()->sort()->values()->all())
        ->toBe(collect([(string) $film->id, (string) $night->id])->sort()->values()->all());

    $one = $this->getJson('/api/v1.2/groups/feed?group_id='.$night->id)->assertOk()->json('data');
    expect($one)->toHaveCount(1);
    expect((string) $one[0]['group_id'])->toBe((string) $night->id);
});

it('shows nothing for a group you are not in', function () {
    $user = gflUser();
    gflGroup($user, 'Film Talk');
    $other = gflGroup(gflUser(), 'Elsewhere');

    Passport::actingAs($user, ['read']);

    $this->getJson('/api/v1.2/groups/feed?group_id='.$other->id)->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/v1.2/groups/feed?group_id=abc')->assertUnprocessable();
});
