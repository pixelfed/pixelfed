<?php

use App\Jobs\VideoPipeline\VideoThumbnailToCloudPipeline;
use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;
use ProtoneMedia\LaravelFFMpeg\Testing\FakeMedia;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['instance.enable_cc' => false]);
    config(['pixelfed.cloud_storage' => true]);
});

function cloudThumbMedia(): Media
{
    $user = User::factory()->create();
    $user->refresh();
    $status = Status::create([
        'profile_id' => $user->profile->id,
        'caption' => 'clip',
        'scope' => 'public',
        'visibility' => 'public',
        'rendered' => '',
    ]);

    return Media::create([
        'profile_id' => $user->profile->id,
        'user_id' => $user->id,
        'status_id' => $status->id,
        'media_path' => 'public/m/_v2/1/aa/bb/clip.mp4',
        'mime' => 'video/mp4',
        'size' => 1024,
        'remote_media' => false,
        'order' => 0,
    ]);
}

// Stores the clip on the local disk and describes its probe result ($duration
// null means the probe reports none).
function fakeCloudThumbMedia(Media $media, ?float $duration): void
{
    Storage::fake('local');
    Storage::disk('local')->put($media->media_path, 'FAKE-MP4-BYTES');

    $described = $duration === null
        ? FFMpeg::metadata(FakeMedia::document([FakeMedia::stream('video')], null, 'mp4'))
        : FFMpeg::video(duration: $duration);

    FFMpeg::fake([$media->media_path => $described]);
}

// The second the saved frame was taken at, read from the compiled command.
function cloudThumbSeekSeconds(string $path): int
{
    $command = FFMpeg::saved($path)->sole()->command;
    $index = array_search('-ss', $command, true);

    return $index === false ? 0 : (int) $command[$index + 1];
}

it('requests frame 0 for a sub-1s video and saves next to the source', function () {
    $media = cloudThumbMedia();

    fakeCloudThumbMedia($media, 0.4);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    FFMpeg::assertSaved('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
    expect(cloudThumbSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(0);
});

it('requests frame 1 for a longer video', function () {
    $media = cloudThumbMedia();

    fakeCloudThumbMedia($media, 5.0);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    expect(cloudThumbSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(1);
});

it('requests frame 0 when the duration is unknown', function () {
    $media = cloudThumbMedia();

    fakeCloudThumbMedia($media, null);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    expect(cloudThumbSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(0);
});
