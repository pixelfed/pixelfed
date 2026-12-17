<?php

use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['instance.stories.enabled' => true]);
    config(['filesystems.default' => 'local']);
});

function fakeStoryVideo($media): void
{
    // Inputs must exist on the disk they are opened from, and a stray input
    // fails, so only a disk-relative path to the stored upload gets probed.
    FFMpeg::fake(['public/_esm.t3/*' => $media])->preventStrayMedia();
}

it('opens the uploaded story video via the local disk with a disk-relative path', function () {
    $user = User::factory()->create();
    $user->refresh();
    $this->actingAs($user);

    fakeStoryVideo(FFMpeg::video(duration: 9.6));

    $response = $this->postJson('/api/web/stories/v1/add', [
        'file' => UploadedFile::fake()->create('story.mp4', 500, 'video/mp4'),
    ]);

    $response->assertOk();
    expect($response->json('media_type'))->toBe('video');
    expect($response->json('media_duration'))->toBe(10);

    // The probe only succeeds for a disk-relative path to the stored file, so a
    // 10s duration shows the controller opened the right path (the regression
    // passed an absolute path).
    $path = Story::whereProfileId($user->profile_id)->firstOrFail()->path;
    expect($path)->not->toStartWith('/');
    expect($path)->not->toContain(storage_path());
    expect($path)->toStartWith('public/_esm.t3/');
    Storage::disk('local')->assertExists($path);

    $story = Story::whereProfileId($user->profile_id)->firstOrFail();
    expect($story->type)->toBe('video');
    expect($story->path)->toBe($path);
});

it('rejects a story video longer than the allowed duration', function () {
    $user = User::factory()->create();
    $user->refresh();
    $this->actingAs($user);

    fakeStoryVideo(FFMpeg::video(duration: 501.0));

    $response = $this->postJson('/api/web/stories/v1/add', [
        'file' => UploadedFile::fake()->create('story.mp4', 500, 'video/mp4'),
    ]);

    $response->assertStatus(422);
    expect(Story::whereProfileId($user->profile_id)->count())->toBe(0);
});

it('stores a zero duration when the video duration cannot be determined', function () {
    $user = User::factory()->create();
    $user->refresh();
    $this->actingAs($user);

    fakeStoryVideo(FFMpeg::metadata(['streams' => [], 'format' => ['format_name' => 'mov,mp4,m4a,3gp,3g2,mj2']]));

    $response = $this->postJson('/api/web/stories/v1/add', [
        'file' => UploadedFile::fake()->create('story.mp4', 500, 'video/mp4'),
    ]);

    $response->assertOk();
    expect($response->json('media_duration'))->toBe(0);
});
