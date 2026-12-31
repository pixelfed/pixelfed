<?php

use App\Jobs\MediaPipeline\MediaStoragePipeline;
use App\Jobs\VideoPipeline\VideoThumbnail;
use App\Models\Media;
use App\Models\User;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\PngEncoder;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;
use ProtoneMedia\LaravelFFMpeg\Testing\FakeMedia;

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

// Stores the clip and describes its probe result ($duration null means the
// probe reports none). Thumbnail saves fail when $failSave is set.
function fakeThumbnailMedia(Media $media, ?float $duration, bool $failSave = false): void
{
    Storage::fake('local');
    Storage::disk('local')->put($media->media_path, 'FAKE-MP4-BYTES');

    $described = match (true) {
        $duration === null => FFMpeg::metadata(FakeMedia::document([FakeMedia::stream('video')], null, 'mp4')),
        default => FFMpeg::video(duration: $duration),
    };

    $fake = FFMpeg::fake([$media->media_path => $described]);

    if ($failSave) {
        $fake->failSaving('*_thumb.jpeg');
    }
}

// The second the saved frame was taken at, read from the compiled command.
function thumbnailSeekSeconds(string $path): int
{
    $command = FFMpeg::saved($path)->sole()->command;
    $index = array_search('-ss', $command, true);

    return $index === false ? 0 : (int) $command[$index + 1];
}

it('generates a frame-0 thumbnail for a sub-1s video and dispatches storage', function () {
    Bus::fake();
    $media = strandedVideoMedia();

    fakeThumbnailMedia($media, 0.4);

    (new VideoThumbnail($media))->handle();

    FFMpeg::assertSaved('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
    expect(thumbnailSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(0);
    expect($media->fresh()->thumbnail_path)->toBe('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
    Bus::assertDispatched(MediaStoragePipeline::class);
});

it('grabs the frame at one second for a longer video', function () {
    Bus::fake();
    $media = strandedVideoMedia();

    fakeThumbnailMedia($media, 5.0);

    (new VideoThumbnail($media))->handle();

    expect(thumbnailSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(1);
    expect($media->fresh()->thumbnail_path)->toBe('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
});

it('falls back to frame 0 when the duration is unknown', function () {
    Bus::fake();
    $media = strandedVideoMedia();

    fakeThumbnailMedia($media, null);

    (new VideoThumbnail($media))->handle();

    FFMpeg::assertSaved('public/m/_v2/1/aa/bb/clip_thumb.jpeg');
    expect(thumbnailSeekSeconds('public/m/_v2/1/aa/bb/clip_thumb.jpeg'))->toBe(0);
});

it('does not strand the video when thumbnail extraction fails', function () {
    Bus::fake();
    $media = strandedVideoMedia();

    fakeThumbnailMedia($media, 0.4, failSave: true);

    (new VideoThumbnail($media))->handle();

    FFMpeg::assertNothingSaved();
    expect($media->fresh()->thumbnail_path)->toBeNull();
    Bus::assertDispatched(MediaStoragePipeline::class);
});

it('saves the colors of the video thumbnail', function () {
    Bus::fake();
    $storage = sys_get_temp_dir().'/pf-palette-'.uniqid();
    app()->useStoragePath($storage);

    $media = strandedVideoMedia();
    $media->update(['thumbnail_path' => 'public/m/_v2/1/aa/bb/clip_thumb.jpeg']);
    fakeThumbnailMedia($media, 0.4, failSave: true);

    $file = $storage.'/app/'.$media->thumbnail_path;
    File::ensureDirectoryExists(dirname($file));
    File::put($file, ImageDriverManager::createImageManager()->createImage(64, 48)->fill('3366cc')->encode(new PngEncoder)->toString());

    try {
        (new VideoThumbnail($media))->handle();

        expect($media->fresh()->palette)->toBe('3366cc')
            ->and($media->fresh()->blurhash)->not->toBe(Blurhash::DEFAULT_HASH);
    } finally {
        File::deleteDirectory($storage);
    }
});
