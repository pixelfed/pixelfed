<?php

require_once dirname(__DIR__, 2).'/Support/ImageFixtures.php';

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserFilter;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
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

function commentMember(Group $group, ?User $user = null, string $role = 'member'): User
{
    $user ??= User::factory()->create();
    $user->refresh();

    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $user->profile_id;
    $member->role = $role;
    $member->local_group = true;
    $member->local_profile = true;
    $member->join_request = false;
    $member->save();

    return $user;
}

function commentGroup(array $metadata = []): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Talk';
    $group->local = true;
    $group->is_private = false;
    $group->metadata = $metadata ?: null;
    $group->save();

    commentMember($group, $owner, 'founder');

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $owner->profile_id;
    $post->type = 'text';
    $post->caption = 'Which lens would you never sell?';
    $post->visibility = 'public';
    $post->reply_count = 0;
    $post->save();

    GroupService::del($group->id);

    return [$owner, $group, $post];
}

it('saves a content warning on a comment', function () {
    [$owner, $group, $post] = commentGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", [
        'content' => 'The ending surprised me.',
        'spoiler_text' => 'Film spoilers',
    ])
        ->assertCreated()
        ->assertJsonPath('sensitive', true)
        ->assertJsonPath('spoiler_text', 'Film spoilers')
        ->assertJsonPath('role', null);
});

it('needs words or a photo', function () {
    [$owner, $group, $post] = commentGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", ['content' => '   '])->assertUnprocessable();
});

it('takes one photo with a comment', function () {
    Storage::fake('local');
    [$owner, $group, $post] = commentGroup();
    Passport::actingAs($owner, ['read', 'write']);

    $res = $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", [
        'media' => fixtureUpload('roll.jpg', 800, 600),
        'alt' => 'A contact sheet',
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($res->json('media_attachments'))->toHaveCount(1);
    expect($res->json('media_attachments.0.description'))->toBe('A contact sheet');
});

it('sorts comments by likes when asked', function () {
    [$owner, $group, $post] = commentGroup();
    $first = GroupComment::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'status_id' => $post->id, 'caption' => 'First', 'likes_count' => 1, 'type' => 'text']);
    $second = GroupComment::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'status_id' => $post->id, 'caption' => 'Second', 'likes_count' => 9, 'type' => 'text']);

    $ids = fn ($res) => collect($res->json('data'))->pluck('id')->all();

    expect($ids($this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments")))->toBe([(string) $first->id, (string) $second->id]);
    expect($ids($this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments?sort=top")))->toBe([(string) $second->id, (string) $first->id]);
    expect($ids($this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments?sort=newest")))->toBe([(string) $second->id, (string) $first->id]);
});

it('sends the top comment and the top level count with posts', function () {
    [$owner, $group, $post] = commentGroup();
    $fan = commentMember($group);
    $comment = fn (string $caption, int $likes, ?int $parent = null) => GroupComment::create([
        'group_id' => $group->id, 'profile_id' => $fan->profile_id, 'status_id' => $post->id, 'caption' => $caption,
        'likes_count' => $likes, 'type' => 'text', 'in_reply_to_id' => $parent,
    ]);
    $comment('First', 1);
    $top = $comment('Most liked', 9);
    $comment('Tied but later', 9);
    $comment('A reply with lots of likes', 50, $top->id);
    GroupLike::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'comment_id' => $top->id]);
    Passport::actingAs($owner, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.top_comment.id', (string) $top->id)
        ->assertJsonPath('data.0.top_comment.favourited', true)
        ->assertJsonPath('data.0.top_level_count', 3)
        ->assertJsonPath('data.0.latest_comment.content_text', 'Tied but later');

    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments?sort=top&limit=1")
        ->assertJsonPath('data.0.id', (string) $top->id);
});

it('leaves people you filter out of the top comment', function () {
    [$owner, $group, $post] = commentGroup();
    $loud = commentMember($group);
    $quiet = commentMember($group);
    GroupComment::create(['group_id' => $group->id, 'profile_id' => $loud->profile_id, 'status_id' => $post->id, 'caption' => 'Loud', 'likes_count' => 20, 'type' => 'text']);
    $kept = GroupComment::create(['group_id' => $group->id, 'profile_id' => $quiet->profile_id, 'status_id' => $post->id, 'caption' => 'Quiet', 'likes_count' => 2, 'type' => 'text']);
    UserFilter::create(['user_id' => $owner->profile_id, 'filterable_id' => $loud->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'mute']);
    Redis::flushdb();
    Passport::actingAs($owner, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.top_comment.id', (string) $kept->id)
        ->assertJsonPath('data.0.top_level_count', 1);
});

it('sends no top comment when nobody has commented', function () {
    [$owner, $group, $post] = commentGroup();
    Passport::actingAs($owner, ['read']);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.top_comment', null)
        ->assertJsonPath('data.0.top_level_count', 0);
});

it('marks comments from moderators', function () {
    [$owner, $group, $post] = commentGroup();
    GroupComment::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'status_id' => $post->id, 'caption' => 'Welcome', 'type' => 'text']);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments")->assertOk()->assertJsonPath('data.0.role', 'founder');
});

it('shows who liked a post to anyone who can read the group', function () {
    [$owner, $group, $post] = commentGroup();
    $fan = commentMember($group);
    GroupLike::create(['group_id' => $group->id, 'profile_id' => $fan->profile_id, 'status_id' => $post->id]);

    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/likes")->assertUnauthorized();

    Passport::actingAs($owner, ['read']);
    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/likes")
        ->assertOk()
        ->assertJsonPath('data.0.id', (string) $fan->profile_id);

    $stranger = User::factory()->create();
    Passport::actingAs($stranger, ['read']);
    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/likes")->assertOk();

    $group->is_private = true;
    $group->save();
    $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/likes")->assertForbidden();
});

it('suggests group members for mentions', function () {
    [$owner, $group, $post] = commentGroup();
    $member = commentMember($group);
    $outsider = User::factory()->create();
    $outsider->refresh();
    $prefix = substr($member->username, 0, 3);

    Passport::actingAs($owner, ['read']);

    $ids = collect($this->getJson("/api/v1.2/groups/{$group->id}/mentions?q={$prefix}")->assertOk()->json())->pluck('id')->all();

    expect($ids)->toContain((string) $member->profile_id);
    expect($ids)->not->toContain((string) $outsider->profile_id);
});

it('only suggests people in the thread when the member list is hidden', function () {
    [$owner, $group, $post] = commentGroup(['hide_members' => true]);
    $quiet = commentMember($group);
    $talker = commentMember($group);
    GroupComment::create(['group_id' => $group->id, 'profile_id' => $talker->profile_id, 'status_id' => $post->id, 'caption' => 'Hi', 'type' => 'text']);

    Passport::actingAs($talker, ['read']);

    $search = fn (User $user) => collect($this->getJson("/api/v1.2/groups/{$group->id}/mentions?q=".substr($user->username, 0, 4)."&post={$post->id}")->assertOk()->json())->pluck('id')->all();

    expect($search($quiet))->not->toContain((string) $quiet->profile_id);
    expect($search($owner))->toContain((string) $owner->profile_id);
});
