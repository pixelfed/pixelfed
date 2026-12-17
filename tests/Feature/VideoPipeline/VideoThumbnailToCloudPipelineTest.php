<?php

use App\Jobs\VideoPipeline\VideoThumbnailToCloudPipeline;
use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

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

// Fakes the opened media. save() throws so the job stops before any storage
// upload, after the frame request has been recorded.
function fakeCloudThumbMedia(?float $duration, ?int &$requested, ?string &$savedPath): void
{
    $exporter = Mockery::mock();
    $exporter->shouldReceive('toDisk')->with('local')->andReturnSelf();
    $exporter->shouldReceive('save')->andReturnUsing(function ($path) use (&$savedPath) {
        $savedPath = $path;

        throw new RuntimeException('stop');
    });

    $probe = Mockery::mock();
    $probe->shouldReceive('duration')->andReturn($duration);

    $opened = Mockery::mock();
    $opened->shouldReceive('probe')->andReturn($probe);
    $opened->shouldReceive('frame')->andReturnUsing(function (...$args) use (&$requested, $exporter) {
        $requested = (int) ($args['at'] ?? $args[0]);

        return $exporter;
    });

    $spy = Mockery::mock();
    $spy->shouldReceive('open')->with('public/m/_v2/1/aa/bb/clip.mp4')->andReturn($opened);
    FFMpeg::swap($spy);
}

it('requests frame 0 for a sub-1s video and saves next to the source', function () {
    $media = cloudThumbMedia();
    $requested = null;
    $savedPath = null;

    fakeCloudThumbMedia(0.4, $requested, $savedPath);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    expect($requested)->toBe(0);
    expect($savedPath)->toBe('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
});

it('requests frame 1 for a longer video', function () {
    $media = cloudThumbMedia();
    $requested = null;
    $savedPath = null;

    fakeCloudThumbMedia(5.0, $requested, $savedPath);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    expect($requested)->toBe(1);
});

it('requests frame 0 when the duration is unknown', function () {
    $media = cloudThumbMedia();
    $requested = null;
    $savedPath = null;

    fakeCloudThumbMedia(null, $requested, $savedPath);

    (new VideoThumbnailToCloudPipeline($media))->handle();

    expect($requested)->toBe(0);
});
