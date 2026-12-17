<?php

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupEdit;
use App\Models\GroupHashtag;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\User;
use App\Services\Groups\GroupEditService;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Storage::fake('local');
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

function editMember(Group $group, ?User $user = null, string $role = 'member'): User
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

function editGroup(): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Talk';
    $group->local = true;
    $group->is_private = false;
    $group->save();

    editMember($group, $owner, 'founder');
    GroupService::del($group->id);

    return [$owner, $group];
}

function editPhotoPost($test, Group $group, User $user, int $photos = 2): array
{
    Passport::actingAs($user, ['read', 'write']);

    $files = [];
    $alt = [];
    for ($i = 0; $i < $photos; $i++) {
        $files[] = UploadedFile::fake()->image("roll-{$i}.jpg", 800, 600);
        $alt[] = "Frame {$i}";
    }

    return $test->post("/api/v1.2/groups/{$group->id}/posts", [
        'content' => 'Two frames from the weekend #film',
        'media' => $files,
        'alt' => $alt,
    ], ['Accept' => 'application/json'])->assertCreated()->json();
}

it('lets the author edit the text of a post and keeps the history', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'First draft', 'visibility' => 'public']);
    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'Second draft', 'media_order' => ''], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('content_text', 'Second draft');

    expect($post->fresh()->edited_at)->not->toBeNull();

    $history = $this->getJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/history")->assertOk()->json();

    expect(collect($history)->pluck('content_text')->all())->toBe(['Second draft', 'First draft']);
});

it('does not record an edit when nothing changed', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Same words', 'visibility' => 'public']);
    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'Same words', 'media_order' => ''], ['Accept' => 'application/json'])->assertOk();

    expect(GroupEdit::count())->toBe(0);
    expect($post->fresh()->edited_at)->toBeNull();
});

it('only lets the author edit a post', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Mine', 'visibility' => 'public']);
    $moderator = editMember($group, null, 'moderator');
    Passport::actingAs($moderator, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'Not yours', 'media_order' => ''], ['Accept' => 'application/json'])->assertForbidden();
});

it('needs words or a photo after an edit', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Words', 'visibility' => 'public']);
    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => '  ', 'media_order' => ''], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('removes, reorders, describes and adds photos', function () {
    [$owner, $group] = editGroup();
    $created = editPhotoPost($this, $group, $owner);
    [$first, $second] = collect($created['media_attachments'])->pluck('id')->all();

    $res = $this->post("/api/v1.2/groups/{$group->id}/posts/{$created['id']}", [
        'content' => 'Two frames from the weekend #film',
        'media_order' => "{$second},n0",
        'media' => [UploadedFile::fake()->image('new.jpg', 600, 800)],
        'alt' => [$second => 'The second frame', 'n0' => 'A new frame'],
    ], ['Accept' => 'application/json'])->assertOk()->json();

    expect($res['media_attachments'])->toHaveCount(2);
    expect($res['media_attachments'][0]['id'])->toBe($second);
    expect(collect($res['media_attachments'])->pluck('description')->all())->toBe(['The second frame', 'A new frame']);
    expect($res['media_attachments'][1]['id'])->not->toBe($first);
});

it('turns a photo post into a text post when every photo is removed', function () {
    [$owner, $group] = editGroup();
    $created = editPhotoPost($this, $group, $owner, 1);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$created['id']}", ['content' => 'Just words now', 'media_order' => ''], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('type', 'text')
        ->assertJsonCount(0, 'media_attachments');
});

it('rejects photos from another post', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Words', 'visibility' => 'public']);
    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'Words', 'media_order' => '999999'], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('re-syncs topics from the edited text', function () {
    [$owner, $group] = editGroup();
    $created = editPhotoPost($this, $group, $owner, 1);
    $photo = $created['media_attachments'][0]['id'];

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$created['id']}", ['content' => 'Same frame #lenses', 'media_order' => $photo], ['Accept' => 'application/json'])->assertOk();

    $names = GroupPostHashtag::whereStatusId($created['id'])->pluck('hashtag_id')->map(fn ($id) => GroupHashtag::find($id)?->name)->all();

    expect($names)->toBe(['lenses']);
});

it('stops after the edit limit', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Words', 'visibility' => 'public']);

    for ($i = 0; $i < GroupEditService::LIMIT; $i++) {
        GroupEdit::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'item_type' => 'post', 'item_id' => $post->id, 'caption' => "Version {$i}"]);
    }

    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'One more', 'media_order' => ''], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('lets the author edit a comment, its warning and its alt text', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Words', 'visibility' => 'public', 'reply_count' => 0]);
    Passport::actingAs($owner, ['read', 'write']);

    $comment = $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", [
        'content' => 'Nice grain',
        'media' => UploadedFile::fake()->image('reply.jpg', 800, 600),
        'alt' => 'A scan',
    ], ['Accept' => 'application/json'])->assertCreated()->json();

    $this->postJson("/api/v1.2/groups/{$group->id}/comments/{$comment['id']}", [
        'content' => 'Lovely grain',
        'sensitive' => true,
        'spoiler_text' => 'Film talk',
        'alt' => 'A scan of a negative',
    ])
        ->assertOk()
        ->assertJsonPath('content_text', 'Lovely grain')
        ->assertJsonPath('spoiler_text', 'Film talk')
        ->assertJsonPath('media_attachments.0.description', 'A scan of a negative');

    $history = $this->getJson("/api/v1.2/groups/{$group->id}/comments/{$comment['id']}/history")->assertOk()->json();

    expect(collect($history)->pluck('content_text')->all())->toBe(['Lovely grain', 'Nice grain']);
});

it('only lets the author edit a comment', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'Words', 'visibility' => 'public']);
    $comment = GroupComment::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'status_id' => $post->id, 'caption' => 'Mine', 'type' => 'text']);
    $other = editMember($group);
    Passport::actingAs($other, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/comments/{$comment->id}", ['content' => 'Not yours'])->assertForbidden();
});

it('forgets the history when a post is deleted', function () {
    [$owner, $group] = editGroup();
    $post = GroupPost::create(['group_id' => $group->id, 'profile_id' => $owner->profile_id, 'type' => 'text', 'caption' => 'First', 'visibility' => 'public']);
    Passport::actingAs($owner, ['read', 'write']);

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}", ['content' => 'Second', 'media_order' => ''], ['Accept' => 'application/json'])->assertOk();
    expect(GroupEdit::count())->toBe(2);

    $this->deleteJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}")->assertOk();

    expect(GroupEdit::count())->toBe(0);
});
