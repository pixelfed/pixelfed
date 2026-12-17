<?php

use App\Jobs\VideoPipeline\VideoHlsPipeline;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use ProtoneMedia\LaravelFFMpeg\HlsExportResult;
use ProtoneMedia\LaravelFFMpeg\InputSelector;
use ProtoneMedia\LaravelFFMpeg\Media as FFMedia;
use ProtoneMedia\LaravelFFMpeg\PendingHlsExport;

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
| These tests assert the recovery logic only. Real HLS output needs ffmpeg
| and fixtures, so the ffmpeg call itself is mocked away — end-to-end
| transcoding is out of scope here.
|
*/

beforeEach(function () {
    Config::set('media.hls.enabled', true);
    Config::set('filesystems.cloud', 's3');
});

// disk()->open()->hls() is the entry chain of the export; hand back the given
// export mock at the end of it.
function hlsFacadeReturning($export): void
{
    $media = Mockery::mock(FFMedia::class);
    $media->shouldReceive('hls')->with(segmentDuration: 16)->andReturn($export);

    $selector = Mockery::mock(InputSelector::class);
    $selector->shouldReceive('open')->andReturn($media);

    FFMpeg::shouldReceive('disk')->with('local')->andReturn($selector);
}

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

    // Stand in for real ffmpeg: opening a source that isn't on disk throws,
    // which with maxExceptions=1 is a permanent failure. The guard must stop
    // the job before it ever reaches this call.
    FFMpeg::shouldReceive('disk')->andReturnUsing(function () {
        throw new RuntimeException('ffmpeg opened a missing source');
    });

    // Source is absent on both disks: the job must log and return instead of
    // throwing.
    (new VideoHlsPipeline($media))->handle();

    $media->refresh();

    expect($media->hls_transcoded_at)->toBeNull();
    expect($media->hls_path)->toBeNull();
});

it('fetches the mp4 from cloud to local before transcoding when the local copy is gone', function () {
    Storage::fake('local');
    Storage::fake('s3');

    $media = makeMissingLocalVideoMedia();

    // Seeded after the first DB access so the lazy refresh can't drop it.
    Cache::forever('video-pipeline:hls:depcheck', 'ok');

    // Only the cloud disk has the source, mirroring a post-upload state.
    Storage::disk('s3')->put($media->media_path, 'FAKE-MP4-BYTES');

    // Mock the transcode so the test asserts the fetch path, not ffmpeg.
    $opener = Mockery::mock(PendingHlsExport::class);
    $opener->shouldReceive('twoPass')->andReturnSelf();
    $opener->shouldReceive('videoOptions')->andReturnSelf();
    $opener->shouldReceive('variant')->andReturnSelf();
    $opener->shouldReceive('toDisk')->andReturnSelf();
    $opener->shouldReceive('save')->once()->andReturnUsing(function () use ($media, &$opener) {
        // At save time the source must already be on the local disk.
        expect(Storage::disk('local')->exists($media->media_path))->toBeTrue();

        return Mockery::mock(HlsExportResult::class);
    });
    hlsFacadeReturning($opener);

    (new VideoHlsPipeline($media))->handle();

    $media->refresh();

    // Transcode ran against the fetched source and completion was recorded.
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

    $variantArgs = [];
    $opener = Mockery::mock(PendingHlsExport::class);
    $opener->shouldReceive('twoPass')->andReturnSelf();
    $opener->shouldReceive('videoOptions')->with(['-g', '48', '-sc_threshold', '0'])->andReturnSelf();
    $opener->shouldReceive('toDisk')->with('local')->andReturnSelf();
    $opener->shouldReceive('variant')->andReturnUsing(function (string $name, callable $configure, ?string $playlist = null, ?string $segments = null) use (&$variantArgs, $opener) {
        $variantArgs = ['name' => $name, 'playlist' => $playlist, 'segments' => $segments];

        return $opener;
    });
    $opener->shouldReceive('save')->once()->with(str_replace('.mp4', '.m3u8', $media->media_path))->andReturn(Mockery::mock(HlsExportResult::class));
    hlsFacadeReturning($opener);

    (new VideoHlsPipeline($media))->handle();

    $prefix = pathinfo($media->media_path, PATHINFO_DIRNAME).'/clip';
    expect($variantArgs['name'])->toBe('2500k');
    expect($variantArgs['playlist'])->toBe($prefix.'_0_2500.m3u8');
    expect($variantArgs['segments'])->toBe($prefix.'_0_2500_%05d.ts');
});
