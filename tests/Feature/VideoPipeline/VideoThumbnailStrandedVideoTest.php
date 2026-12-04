<?php

use App\Jobs\MediaPipeline\MediaStoragePipeline;
use App\Jobs\VideoPipeline\VideoThumbnail;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

uses(LazilyRefreshDatabase::class);

// Builds the media row the job deserializes. A status_id is set so the job's
// cache-busting branch runs, matching production.
function strandedVideoMedia(): Media
{
    $user = User::factory()->create();
    $user->refresh();

    return Media::create([
        'profile_id' => $user->profile->id,
        'user_id' => $user->id,
        'status_id' => null,
        'media_path' => 'public/m/_v2/1/aa/bb/clip.mp4',
        'mime' => 'video/mp4',
        'size' => 1024,
        'remote_media' => false,
        'order' => 0,
    ]);
}

// Fakes the opened media: probe() reports $duration, and frame(at:) records the
// requested second before handing back an exporter whose save() runs $save.
function fakeThumbnailMedia(?float $duration, ?int &$requested, ?Closure $save = null): void
{
    $exporter = Mockery::mock();
    $exporter->shouldReceive('toDisk')->with('local')->andReturnSelf();
    $exporter->shouldReceive('save')->andReturnUsing($save ?? fn () => 'saved');

    $probe = Mockery::mock();
    $probe->shouldReceive('duration')->andReturn($duration);

    $opened = Mockery::mock();
    $opened->shouldReceive('probe')->andReturn($probe);
    $opened->shouldReceive('frame')->andReturnUsing(function (...$args) use (&$requested, $exporter) {
        $requested = (int) ($args['at'] ?? $args[0]);

        return $exporter;
    });

    $spy = Mockery::mock();
    $spy->shouldReceive('open')->andReturn($opened);
    FFMpeg::swap($spy);
}

it('generates a frame-0 thumbnail for a sub-1s video and dispatches storage', function () {
    Bus::fake();
    $media = strandedVideoMedia();
    $requestedSeconds = null;

    fakeThumbnailMedia(0.4, $requestedSeconds);

    (new VideoThumbnail($media))->handle();

    expect($requestedSeconds)->toBe(0);
    expect($media->fresh()->thumbnail_path)->toBe('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
    Bus::assertDispatched(MediaStoragePipeline::class);
});

it('grabs the frame at one second for a longer video', function () {
    Bus::fake();
    $media = strandedVideoMedia();
    $requestedSeconds = null;

    fakeThumbnailMedia(5.0, $requestedSeconds);

    (new VideoThumbnail($media))->handle();

    expect($requestedSeconds)->toBe(1);
    expect($media->fresh()->thumbnail_path)->toBe('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
});

it('falls back to frame 0 when the duration is unknown', function () {
    Bus::fake();
    $media = strandedVideoMedia();
    $requestedSeconds = null;

    fakeThumbnailMedia(null, $requestedSeconds);

    (new VideoThumbnail($media))->handle();

    expect($requestedSeconds)->toBe(0);
});

it('does not strand the video when thumbnail extraction fails', function () {
    Bus::fake();
    $media = strandedVideoMedia();
    $requestedSeconds = null;

    fakeThumbnailMedia(0.4, $requestedSeconds, fn () => throw new RuntimeException('seek past EOF'));

    (new VideoThumbnail($media))->handle();

    expect($media->fresh()->thumbnail_path)->toBeNull();
    Bus::assertDispatched(MediaStoragePipeline::class);
});
