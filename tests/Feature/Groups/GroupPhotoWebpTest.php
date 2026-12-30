<?php

use App\Models\Group;
use App\Models\GroupMedia;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\User;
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
        'pixelfed.image_quality' => 80,
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function webpGroup(): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Talk';
    $group->local = true;
    $group->is_private = false;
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
    $post->caption = 'Share your best frame';
    $post->visibility = 'public';
    $post->reply_count = 0;
    $post->save();

    GroupService::del($group->id);
    Passport::actingAs($owner, ['read', 'write']);

    return [$owner, $group, $post];
}

function webpStored(Group $group, GroupPost $post, string $name, int $width, int $height, array $attrs = []): GroupMedia
{
    $path = "public/g1/test/{$post->id}/{$name}";
    Storage::put($path, UploadedFile::fake()->image($name, $width, $height)->getContent());

    $media = new GroupMedia;
    $media->group_id = $group->id;
    $media->profile_id = $post->profile_id;
    $media->status_id = $post->id;
    $media->media_path = $path;
    $media->mime = str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg';
    $media->size = Storage::size($path);
    $media->forceFill($attrs);
    $media->save();

    return $media;
}

it('stores new group photos as webp no larger than 2048 pixels', function () {
    [, $group] = webpGroup();

    $res = $this->post("/api/v1.2/groups/{$group->id}/posts", [
        'content' => 'Fresh roll',
        'media' => [UploadedFile::fake()->image('wide.jpg', 3000, 2000)],
    ], ['Accept' => 'application/json'])->assertCreated()->json();

    $media = GroupMedia::findOrFail($res['media_attachments'][0]['id']);

    expect($media->mime)->toBe('image/webp');
    expect($media->media_path)->toEndWith('.webp');
    expect((int) $media->width)->toBe(2048);
    expect((int) $media->height)->toBeGreaterThanOrEqual(1365)->toBeLessThanOrEqual(1366);
    expect((int) $media->size)->toBe(Storage::size($media->media_path));
    expect($media->metadata['webp']['from'])->toBe('image/jpeg');
    expect(getimagesize(Storage::path($media->media_path))['mime'])->toBe('image/webp');
    expect(Storage::files(dirname($media->media_path)))->toBe([$media->media_path]);
    expect($res['media_attachments'][0]['meta']['original']['width'])->toBe(2048);
});

it('converts png uploads and keeps small photos at their size', function () {
    [, $group] = webpGroup();

    $res = $this->post("/api/v1.2/groups/{$group->id}/posts", [
        'content' => 'Screenshot of my scanner settings',
        'media' => [UploadedFile::fake()->image('settings.png', 800, 600)],
    ], ['Accept' => 'application/json'])->assertCreated()->json();

    $media = GroupMedia::findOrFail($res['media_attachments'][0]['id']);

    expect($media->mime)->toBe('image/webp');
    expect([(int) $media->width, (int) $media->height])->toBe([800, 600]);
    expect($media->metadata['webp']['from'])->toBe('image/png');
});

it('converts comment photos', function () {
    [, $group, $post] = webpGroup();

    $this->post("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", [
        'media' => UploadedFile::fake()->image('reply.jpg', 2400, 3200),
    ], ['Accept' => 'application/json'])->assertCreated();

    $media = GroupMedia::query()->where('is_comment', true)->firstOrFail();

    expect($media->mime)->toBe('image/webp');
    expect((int) $media->height)->toBe(2048);
    expect((int) $media->width)->toBe(1536);
});

it('converts existing local group photos with the command', function () {
    [, $group, $post] = webpGroup();
    $old = webpStored($group, $post, 'old.jpg', 2500, 2500);
    $original = $old->media_path;
    $remote = webpStored($group, $post, 'remote.jpg', 400, 400, ['url' => 'https://remote.example/photo.jpg']);
    $skipped = webpStored($group, $post, 'skip.jpg', 400, 400, ['skip_optimize' => true]);

    $this->artisan('groups:photos-webp', ['--dry-run' => true])
        ->expectsOutput('1 group photo to convert.')
        ->assertSuccessful();

    expect($old->fresh()->mime)->toBe('image/jpeg');

    $this->artisan('groups:photos-webp')->assertSuccessful();

    $fresh = $old->fresh();
    expect($fresh->mime)->toBe('image/webp');
    expect([(int) $fresh->width, (int) $fresh->height])->toBe([2048, 2048]);
    Storage::assertMissing($original);
    Storage::assertExists($fresh->media_path);
    expect($remote->fresh()->mime)->toBe('image/jpeg');
    expect($skipped->fresh()->mime)->toBe('image/jpeg');

    $this->artisan('groups:photos-webp', ['--dry-run' => true])
        ->expectsOutput('0 group photos to convert.')
        ->assertSuccessful();
});

it('keeps the original file when asked', function () {
    [, $group, $post] = webpGroup();
    $old = webpStored($group, $post, 'keep.png', 600, 400);
    $original = $old->media_path;

    $this->artisan('groups:photos-webp', ['--keep-originals' => true])->assertSuccessful();

    $fresh = $old->fresh();
    expect($fresh->mime)->toBe('image/webp');
    Storage::assertExists($original);
    Storage::assertExists($fresh->media_path);
});

it('stops after the limit', function () {
    [, $group, $post] = webpGroup();
    $first = webpStored($group, $post, 'one.jpg', 300, 300);
    $second = webpStored($group, $post, 'two.jpg', 300, 300);

    $this->artisan('groups:photos-webp', ['--limit' => 1])->assertSuccessful();

    expect($first->fresh()->mime)->toBe('image/webp');
    expect($second->fresh()->mime)->toBe('image/jpeg');
});
