<?php

use App\Jobs\VideoPipeline\VideoHlsPipeline;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| HLS transcode — resilient to a missing local source
|--------------------------------------------------------------------------
|
| On cloud-storage instances the local mp4 can be uploaded and unlinked
| before the HLS job runs (the two run on separate queues). The job used to
| open the local file with no existence check and no fallback, so with
| maxExceptions=1 it failed permanently the moment the source was gone.
|
| These tests assert the recovery logic and the export settings only. The
| ffmpeg call is faked, so no binary or media fixture is needed.
|
*/

beforeEach(function () {
    Config::set('media.hls.enabled', true);
    Config::set('filesystems.cloud', 's3');
});

function makeMissingLocalVideoMedia(): Media
{
    $user = User::factory()->create();
    $user->refresh();
    $pid = $user->profile->id;

    return Media::create([
        'profile_id' => $pid,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v/'.$pid.'/clip.mp4',
        'mime' => 'video/mp4',
        'size' => 1024,
        'remote_media' => false,
        'order' => 0,
        'hls_transcoded_at' => null,
    ]);
}

it('does not permanently fail when the local mp4 is missing and no cloud copy exists', function () {
    Storage::fake('local');
    Storage::fake('s3');
    $media = makeMissingLocalVideoMedia();

    // Satisfy the ffmpeg dependency gate so execution reaches the missing
    // source guard rather than returning early on a host without the binary.
    // Seeded after the first DB access so the lazy refresh can't drop it.
    Cache::forever('video-pipeline:hls:depcheck', 'ok');

    // Opening a source that isn't on disk fails, which with maxExceptions=1 is
    // a permanent failure. The guard must stop the job before it exports.
    FFMpeg::fake();

    // Source is absent on both disks: the job must log and return instead of
    // throwing.
    (new VideoHlsPipeline($media))->handle();

    $media->refresh();
    expect($media->hls_transcoded_at)->toBeNull();
    expect($media->hls_path)->toBeNull();
    FFMpeg::assertNothingSaved();
});

it('fetches the mp4 from cloud to local before transcoding when the local copy is gone', function () {
    Storage::fake('local');
    Storage::fake('s3');
    $media = makeMissingLocalVideoMedia();

    // Seeded after the first DB access so the lazy refresh can't drop it.
    Cache::forever('video-pipeline:hls:depcheck', 'ok');

    // Only the cloud disk has the source, mirroring a post-upload state.
    Storage::disk('s3')->put($media->media_path, 'FAKE-MP4-BYTES');

    // The fake only opens inputs that exist on their disk, so a saved export
    // shows the source was fetched to the local disk first.
    FFMpeg::fake();

    (new VideoHlsPipeline($media))->handle();

    $media->refresh();

    // Transcode ran against the fetched source and completion was recorded.
    FFMpeg::assertSaved(str_replace('.mp4', '.m3u8', $media->media_path));
    expect($media->hls_transcoded_at)->not->toBeNull();
    expect($media->hls_path)->toBe(str_replace('.mp4', '.m3u8', $media->media_path));

    // The temporary local copy the job pulled down is cleaned up afterwards.
    expect(Storage::disk('local')->exists($media->media_path))->toBeFalse();
});

it('names the variant playlist and segments with the flat prefix used for cleanup', function () {
    Storage::fake('local');
    Config::set('media.hls.bitrate', 2500);
    $media = makeMissingLocalVideoMedia();
    Cache::forever('video-pipeline:hls:depcheck', 'ok');
    Storage::disk('local')->put($media->media_path, 'FAKE-MP4-BYTES');
    FFMpeg::fake();

    (new VideoHlsPipeline($media))->handle();

    $prefix = pathinfo($media->media_path, PATHINFO_DIRNAME).'/clip';
    $export = FFMpeg::saved(str_replace('.mp4', '.m3u8', $media->media_path))->sole();

    expect($export->variants)->toBe(['2500k']);
    expect($export->paths)->toContain($prefix.'_0_2500.m3u8');
    expect($export->paths)->toContain($prefix.'_0_2500_00000.ts');
});

it('exports the HLS variant with a 48-frame keyframe interval and no scene-cut keyframes', function () {
    Storage::fake('local');
    Config::set('media.hls.bitrate', 1000);
    $media = makeMissingLocalVideoMedia();
    Cache::forever('video-pipeline:hls:depcheck', 'ok');
    Storage::disk('local')->put($media->media_path, 'FAKE-MP4-BYTES');
    FFMpeg::fake();

    (new VideoHlsPipeline($media))->handle();

    $variant = FFMpeg::saved(str_replace('.mp4', '.m3u8', $media->media_path))->sole()->variant('1000k');

    expect($variant->hasOption('-g:v', 48))->toBeTrue();
    expect($variant->hasOption('-keyint_min:v', 48))->toBeTrue();
    expect($variant->hasOption('-sc_threshold:v', 0))->toBeTrue();
});
