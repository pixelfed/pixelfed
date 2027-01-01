<?php

require_once dirname(__DIR__, 2).'/Support/ImageFixtures.php';

use App\Jobs\GroupsPipeline\GroupImageBackfillPipeline;
use App\Jobs\GroupsPipeline\GroupImageClearPipeline;
use App\Jobs\GroupsPipeline\GroupImageCopyPipeline;
use App\Models\Group;
use App\Models\GroupImageCopy;
use App\Models\GroupMedia;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Models\User;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupImageCopyService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupRemoteMediaService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Cache::flush();
    config([
        'instance.enable_cc' => false,
        'instance.restricted.enabled' => false,
        'groups.enabled' => true,
        'groups.federation' => true,
        'groups.federation_remote' => true,
        'federation.activitypub.enabled' => true,
        'groups.images.storage' => 'local',
        'groups.images.avatars' => true,
        'groups.images.photos' => true,
        'groups.images.links' => true,
        'groups.images.keep_days' => 90,
        'pixelfed.cloud_storage' => false,
        'media.storage.remote.cloud' => false,
        'filesystems.default' => 'local',
    ]);

    Storage::fake('local');
    Bus::fake([GroupImageCopyPipeline::class]);

    foreach (['lemmy.example', config('pixelfed.domain.app')] as $host) {
        Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', $host), ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']], 3600);
    }

    Cache::put('instances:banned:domains', [], 1209600);
});

afterEach(function () {
    Redis::flushdb();
});

function imgBytes(int $width = 800, int $height = 600): string
{
    $file = fixtureUpload('photo.jpg', $width, $height);

    return file_get_contents($file->getRealPath());
}

function imgServe(?string $bytes = null, string $mime = 'image/jpeg', int $status = 200): void
{
    $bytes ??= imgBytes();

    Http::fake(fn ($request) => $request->method() === 'HEAD'
        ? Http::response('', $status, ['Content-Type' => $mime, 'Content-Length' => (string) strlen($bytes)])
        : Http::response($bytes, $status, ['Content-Type' => $mime, 'Content-Length' => (string) strlen($bytes)]));
}

function imgUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function imgGroup(bool $member = true, string $slug = 'film'): Group
{
    $actor = Profile::factory()->remote()->create([
        'username' => '@'.$slug.'@lemmy.example',
        'domain' => 'lemmy.example',
        'remote_url' => 'https://lemmy.example/c/'.$slug,
        'inbox_url' => 'https://lemmy.example/c/'.$slug.'/inbox',
        'last_fetched_at' => now(),
    ]);

    $group = new Group;
    $group->local = false;
    $group->remote_url = 'https://lemmy.example/c/'.$slug;
    $group->inbox_url = 'https://lemmy.example/c/'.$slug.'/inbox';
    $group->acct = $slug.'@lemmy.example';
    $group->domain = 'lemmy.example';
    $group->actor_id = $actor->id;
    $group->name = 'Film';
    $group->activitypub = true;
    $group->discoverable = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->metadata = [
        'avatar' => ['url' => 'https://lemmy.example/pictrs/image/avatar.jpg'],
        'header' => ['url' => 'https://lemmy.example/pictrs/image/header.jpg'],
        'url' => 'https://lemmy.example/c/'.$slug,
        'software' => 'lemmy',
    ];
    $group->remote_fetched_at = now();
    $group->save();

    if ($member) {
        $row = new GroupMember;
        $row->group_id = $group->id;
        $row->profile_id = imgUser()->profile_id;
        $row->role = 'member';
        $row->local_group = 0;
        $row->local_profile = 1;
        $row->join_request = 0;
        $row->approved_at = now();
        $row->save();
    }

    return $group->fresh();
}

function imgPost(Group $group, ?string $link = null): GroupPost
{
    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $group->actor_id;
    $post->type = 'photo';
    $post->caption = 'Fog on the river';
    $post->visibility = 'public';
    $post->remote_url = 'https://lemmy.example/post/'.random_int(1, 999999);
    $post->metadata = $link ? json_encode(['link' => ['url' => 'https://news.example/story', 'image' => $link]]) : null;
    $post->save();

    return $post;
}

function imgMedia(Group $group, GroupPost $post, string $url = 'https://lemmy.example/pictrs/image/a.jpg'): GroupMedia
{
    $ids = GroupRemoteMediaService::attach($group, $post, [['url' => $url, 'mime' => null, 'name' => null, 'width' => null, 'height' => null, 'blurhash' => null]]);

    return GroupMedia::query()->findOrFail($ids[0]);
}

it('picks where copies go from the old env setting until an admin chooses', function () {
    config(['groups.images.storage' => null]);
    expect(GroupImageCopyService::storage())->toBe('off');

    config(['media.storage.remote.cloud' => true, 'pixelfed.cloud_storage' => true]);
    expect(GroupImageCopyService::storage())->toBe('cloud');

    config(['groups.images.storage' => 'local']);
    expect(GroupImageCopyService::storage())->toBe('local');

    config(['groups.images.storage' => 'cloud', 'pixelfed.cloud_storage' => false]);
    expect(GroupImageCopyService::active())->toBeFalse()
        ->and(GroupImageCopyService::enabled('photo'))->toBeFalse();
});

it('copies a photo as WebP on this server and shows the copy', function () {
    Bus::fake([GroupImageCopyPipeline::class]);
    imgServe(imgBytes(5000, 3000));
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));

    Bus::assertDispatched(GroupImageCopyPipeline::class, fn ($job) => $job->kind() === 'photo' && $job->itemId() === (int) $media->id);

    $copy = GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id);
    $media->refresh();

    expect($copy->failed)->toBeFalse()
        ->and($copy->path)->toEndWith('.webp')
        ->and($media->cdn_url)->toBe($copy->url)
        ->and((int) $media->is_cached)->toBe(1)
        ->and($media->url)->toBe('https://lemmy.example/pictrs/image/a.jpg')
        ->and(GroupMediaService::entity($media)['url'])->toBe($copy->url)
        ->and(GroupMediaService::entity($media)['remote_url'])->toBe('https://lemmy.example/pictrs/image/a.jpg');

    $stored = Storage::disk('local')->get($copy->path);
    $info = getimagesizefromstring($stored);

    expect(substr($stored, 8, 4))->toBe('WEBP')
        ->and(max($info[0], $info[1]))->toBe(4096)
        ->and(GroupImageCopyService::stats()['count'])->toBe(1);
});

it('does not queue copies when the kind is off', function () {
    Bus::fake([GroupImageCopyPipeline::class]);
    $group = imgGroup();

    config(['groups.images.photos' => false]);
    imgMedia($group, imgPost($group));

    config(['groups.images.photos' => true, 'groups.images.storage' => 'off']);
    imgMedia($group, imgPost($group), 'https://lemmy.example/pictrs/image/b.jpg');

    Bus::assertNotDispatched(GroupImageCopyPipeline::class);
});

it('resizes avatars and keeps them only while someone here is in the group', function () {
    imgServe(imgBytes(1200, 1200));
    $group = imgGroup();

    $copy = GroupImageCopyService::copy('avatar', (int) $group->id);
    $info = getimagesizefromstring(Storage::disk('local')->get($copy->path));

    expect($info[0])->toBe(400)
        ->and($group->fresh()->metadata['avatar']['copy'])->toBe($copy->url)
        ->and(GroupApiService::group($group->id)['avatar'])->toBe($copy->url);

    GroupMember::query()->where('group_id', $group->id)->delete();
    GroupImageCopyService::expire();

    expect(GroupImageCopy::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($copy->path))->toBeFalse()
        ->and($group->fresh()->metadata['avatar'])->toBe(['url' => 'https://lemmy.example/pictrs/image/avatar.jpg'])
        ->and(GroupApiService::group($group->id)['avatar'])->toBe('https://lemmy.example/pictrs/image/avatar.jpg');
});

it('does not copy avatars for groups nobody here joined', function () {
    imgServe();
    $group = imgGroup(false);

    expect(GroupImageCopyService::copy('avatar', (int) $group->id))->toBeNull();
    Http::assertNothingSent();
});

it('removes photo copies once they are old and goes back to the original', function () {
    imgServe();
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));
    $copy = GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id);

    $this->travel(89)->days();
    expect(GroupImageCopyService::expire())->toBe(0);

    config(['groups.images.keep_days' => 0]);
    $this->travel(400)->days();
    expect(GroupImageCopyService::expire())->toBe(0);

    config(['groups.images.keep_days' => 90]);
    expect(GroupImageCopyService::expire())->toBe(1);

    $media->refresh();
    expect($media->cdn_url)->toBe($media->url)
        ->and((int) $media->is_cached)->toBe(0)
        ->and(Storage::disk('local')->exists($copy->path))->toBeFalse();
});

it('records images it could not copy and waits before trying again', function () {
    imgServe('<html>nope</html>', 'text/html');
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));

    $copy = GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id);

    expect($copy->failed)->toBeTrue()
        ->and($media->fresh()->cdn_url)->toBe($media->url)
        ->and(GroupImageCopyService::stats()['failed'])->toBe(1);

    expect(GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id))->toBeNull();
    Http::assertSentCount(1);
});

it('refuses images that are too big', function () {
    config(['pixelfed.max_photo_size' => 1]);
    imgServe(imgBytes(2000, 2000));
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));

    expect(GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id)->failed)->toBeTrue();
});

it('copies link preview images and shows them on the post', function () {
    imgServe();
    $group = imgGroup();
    $post = imgPost($group, 'https://lemmy.example/pictrs/image/card.jpg');

    $copy = GroupImageCopyService::copy('link', (int) $group->id, (int) $post->id);
    $rendered = GroupApiService::post($group->id, $post->id, null);

    expect($rendered['link']['image'])->toBe($copy->url)
        ->and($rendered['link']['url'])->toBe('https://news.example/story');
});

it('drops copies when the post is deleted', function () {
    imgServe();
    $group = imgGroup();
    $post = imgPost($group, 'https://lemmy.example/pictrs/image/card.jpg');
    $media = imgMedia($group, $post);
    $photo = GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id);
    $link = GroupImageCopyService::copy('link', (int) $group->id, (int) $post->id);

    GroupContentService::deletePost($group, $post->fresh(), (int) $group->actor_id, null, false);

    expect(GroupImageCopy::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($photo->path))->toBeFalse()
        ->and(Storage::disk('local')->exists($link->path))->toBeFalse();
});

it('picks up photos copied before the copies table existed', function () {
    config(['filesystems.cloud' => 'local']);
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));
    $media->is_cached = 1;
    $media->media_path = 'public/g/legacy/a.jpg';
    $media->cdn_url = 'https://cdn.example/public/g/legacy/a.jpg';
    $media->size = 1234;
    $media->save();
    Storage::disk('local')->put('public/g/legacy/a.jpg', 'x');

    expect(GroupImageCopyService::adopt())->toBe(1)
        ->and(GroupImageCopyService::adopt())->toBe(0);

    $copy = GroupImageCopy::query()->firstOrFail();
    expect($copy->path)->toBe('public/g/legacy/a.jpg')
        ->and($copy->size)->toBe(1234);

    $this->travel(91)->days();
    GroupImageCopyService::expire();

    $media->refresh();
    expect($media->cdn_url)->toBe($media->url)
        ->and($media->media_path)->toBe('remote/p/'.$media->status_id.'/1')
        ->and(Storage::disk('local')->exists('public/g/legacy/a.jpg'))->toBeFalse();
});

it('queues avatars, headers and recent photos when copying existing images', function () {
    Bus::fake([GroupImageCopyPipeline::class, GroupImageBackfillPipeline::class]);
    $group = imgGroup();
    imgGroup(false, 'quiet');
    config(['groups.images.photos' => false]);
    $recent = imgMedia($group, imgPost($group));
    $old = imgMedia($group, imgPost($group), 'https://lemmy.example/pictrs/image/old.jpg');
    GroupMedia::query()->whereKey($old->id)->update(['created_at' => now()->subDays(120)]);
    config(['groups.images.photos' => true]);

    (new GroupImageBackfillPipeline)->handle();
    Bus::assertDispatched(GroupImageCopyPipeline::class, fn ($job) => $job->kind() === 'avatar' && $job->groupId() === (int) $group->id);
    Bus::assertDispatched(GroupImageCopyPipeline::class, fn ($job) => $job->kind() === 'header');
    Bus::assertDispatchedTimes(GroupImageCopyPipeline::class, 2);
    Bus::assertDispatched(GroupImageBackfillPipeline::class, fn ($job) => $job->stage() === 'photos');

    (new GroupImageBackfillPipeline(null, 'photos'))->handle();
    Bus::assertDispatched(GroupImageCopyPipeline::class, fn ($job) => $job->kind() === 'photo' && $job->itemId() === (int) $recent->id);
    Bus::assertNotDispatched(GroupImageCopyPipeline::class, fn ($job) => $job->itemId() === (int) $old->id);
});

it('clears every copy and puts the originals back', function () {
    imgServe();
    $group = imgGroup();
    $media = imgMedia($group, imgPost($group));
    GroupImageCopyService::copy('photo', (int) $group->id, (int) $media->id);
    GroupImageCopyService::copy('avatar', (int) $group->id);
    GroupImageCopyService::setState('clearing');

    (new GroupImageClearPipeline)->handle();

    expect(GroupImageCopy::query()->count())->toBe(0)
        ->and($media->fresh()->cdn_url)->toBe($media->url)
        ->and($group->fresh()->metadata['avatar'])->not->toHaveKey('copy')
        ->and(GroupImageCopyService::stats()['state'])->toBeNull();
});

it('saves image settings and refuses cloud storage that is not set up', function () {
    config(['instance.enable_cc' => true]);
    actingAsAdminApi();

    $base = ['enabled' => true, 'federation' => true, 'create_mode' => 'everyone', 'create_max' => 10, 'member_max' => 0];

    $this->putJson('/api/v1.2/admin/groups/settings', [...$base, 'images_storage' => 'cloud'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('images_storage');

    $this->putJson('/api/v1.2/admin/groups/settings', [...$base, 'images_keep_days' => 45])
        ->assertStatus(422)
        ->assertJsonValidationErrors('images_keep_days');

    $this->putJson('/api/v1.2/admin/groups/settings', [
        ...$base,
        'images_storage' => 'local',
        'images_photos' => false,
        'images_links' => true,
        'images_keep_days' => 365,
    ])->assertOk()
        ->assertJsonPath('images_storage', 'local')
        ->assertJsonPath('images_photos', false)
        ->assertJsonPath('images_links', true)
        ->assertJsonPath('images_keep_days', 365)
        ->assertJsonPath('cloud_ready', false)
        ->assertJsonPath('images.count', 0);
});

it('starts copying or clearing from the admin, one at a time', function () {
    Bus::fake([GroupImageBackfillPipeline::class, GroupImageClearPipeline::class]);
    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/groups/images/copy')->assertOk()->assertJsonPath('state', 'copying');
    Bus::assertDispatched(GroupImageBackfillPipeline::class, fn ($job) => $job->groupId() === null);

    $this->postJson('/api/v1.2/admin/groups/images/clear')->assertStatus(422);

    GroupImageCopyService::setState(null);
    $this->postJson('/api/v1.2/admin/groups/images/clear')->assertOk()->assertJsonPath('state', 'clearing');
    Bus::assertDispatched(GroupImageClearPipeline::class);

    GroupImageCopyService::setState(null);
    config(['groups.images.storage' => 'off']);
    $this->postJson('/api/v1.2/admin/groups/images/copy')->assertStatus(422);
});

it('copies one group from the admin list', function () {
    Bus::fake([GroupImageBackfillPipeline::class]);
    $group = imgGroup();
    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'images'])->assertOk();
    Bus::assertDispatched(GroupImageBackfillPipeline::class, fn ($job) => $job->groupId() === (int) $group->id);

    config(['groups.images.storage' => 'off']);
    $this->postJson("/api/v1.2/admin/groups/{$group->id}/action", ['action' => 'images'])->assertStatus(422);
});
