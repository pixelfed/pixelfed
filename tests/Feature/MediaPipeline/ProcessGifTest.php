<?php

use App\Http\Controllers\StatusController;
use App\Jobs\MediaPipeline\MediaStoragePipeline;
use App\Jobs\MediaPipeline\ProcessImage;
use App\Models\Media;
use App\Models\User;
use App\Services\Media\GifVideo;
use App\Services\Media\ImageProcessor;
use App\Services\MediaService;
use App\Transformer\Api\Mastodon\v1\MediaTransformer as MastodonMediaTransformer;
use App\Transformer\Api\MediaTransformer;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\GifEncoder;
use Intervention\Image\ImageManager;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    try {
        ImageDriverManager::createImageManager()->createImage(1, 1);
    } catch (Throwable $e) {
        test()->markTestSkipped('Image driver "'.config('image.driver').'" is not available: '.$e->getMessage());
    }

    if (! function_exists('imagewebp')) {
        test()->markTestSkipped('GD was built without WebP');
    }

    Config::set('filesystems.default', 's3');
    Config::set('pixelfed.optimize_image', true);
    Storage::fake('s3', ['url' => 'https://cdn.test']);
    Bus::fake([MediaStoragePipeline::class]);
});

function processGifFfmpeg(): void
{
    $result = Process::run([GifVideo::binary(), '-hide_banner', '-encoders']);

    if (! $result->successful() || ! str_contains($result->output(), 'libx264')) {
        test()->markTestSkipped('ffmpeg with libx264 is not available');
    }
}

function processGifAnimated(int $width, int $height, bool $transparent = false): string
{
    $frame = function (int $r, int $g, int $b) use ($width, $height, $transparent): string {
        $im = imagecreatetruecolor($width, $height);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledrectangle($im, $transparent ? intdiv($width, 2) : 0, 0, $width - 1, $height - 1, imagecolorallocate($im, $r, $g, $b));
        ob_start();
        imagepng($im);

        return ob_get_clean();
    };

    return (new ImageManager(new GdDriver))
        ->createImage($width, $height, function ($animation) use ($frame) {
            $animation->add($frame(204, 51, 51), 0.2);
            $animation->add($frame(51, 102, 204), 0.2);
        })
        ->encode(new GifEncoder)
        ->toString();
}

function processGifStill(int $width, int $height): string
{
    $im = imagecreatetruecolor($width, $height);
    imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, imagecolorallocate($im, 51, 153, 102));
    ob_start();
    imagegif($im);

    return ob_get_clean();
}

function processGifSeed(string $bytes, string $filename = 'clip.gif', array $attributes = [], string $disk = 's3'): Media
{
    $user = User::factory()->create();
    $user->refresh();
    $pid = $user->profile->id;
    $path = 'public/m/_v2/'.$pid.'/aa/bb/'.$filename;

    Storage::disk($disk)->put($path, $bytes);

    return Media::create(array_merge([
        'profile_id' => $pid,
        'user_id' => $user->id,
        'media_path' => $path,
        'mime' => 'image/gif',
        'size' => strlen($bytes),
        'remote_media' => false,
        'order' => 0,
    ], $attributes));
}

function processGifPixel(string $bytes, int $x, int $y): array
{
    $im = imagecreatefromstring($bytes);
    $color = imagecolorsforindex($im, imagecolorat($im, $x, $y));

    return [$color['red'], $color['green'], $color['blue']];
}

it('turns an animated GIF into a looping MP4 with a still poster on white', function () {
    processGifFfmpeg();
    $media = processGifSeed(processGifAnimated(400, 300, true));
    $disk = Storage::disk('s3');
    $gif = $media->media_path;

    (new ProcessImage($media))->handle();
    $media->refresh();
    $video = $disk->get($media->media_path);
    $poster = $disk->get($media->thumbnail_path);

    expect($media->mime)->toBe('video/mp4')
        ->and($media->is_gifv)->toBeTrue()
        ->and($media->media_path)->toEndWith('/clip.mp4')
        ->and(substr($video, 4, 4))->toBe('ftyp')
        ->and($disk->exists($gif))->toBeFalse()
        ->and($media->thumbnail_path)->toEndWith('/clip_thumb.webp')
        ->and(substr($poster, 0, 4).substr($poster, 8, 4))->toBe('RIFFWEBP')
        ->and(array_slice(getimagesizefromstring($poster), 0, 2))->toBe([400, 300])
        ->and(min(processGifPixel($poster, 10, 10)))->toBeGreaterThanOrEqual(245)
        ->and(processGifPixel($poster, 390, 10)[0])->toBeGreaterThan(150)
        ->and([$media->width, $media->height])->toEqual([400, 300])
        ->and($media->blurhash)->not->toBe(Blurhash::DEFAULT_HASH)
        ->and($media->palette)->toMatch('/^([0-9a-f]{6}){1,3}$/')
        ->and($media->processed_at)->not->toBeNull()
        ->and($media->statusMime())->toBe('image/gif')
        ->and((new MediaTransformer)->transform($media)['type'])->toBe('gifv')
        ->and((new MastodonMediaTransformer)->transform($media)['type'])->toBe('gifv');

    Bus::assertDispatched(MediaStoragePipeline::class);
});

it('keeps the GIF file next to the MP4 when asked to', function () {
    processGifFfmpeg();
    $media = processGifSeed(processGifAnimated(120, 80));
    $gif = $media->media_path;

    (new ProcessImage($media, ImageProcessor::MODE_THUMBNAIL, keepOriginal: true))->handle();
    $media->refresh();

    expect($media->is_gifv)->toBeTrue()
        ->and(Storage::disk('s3')->exists($gif))->toBeTrue()
        ->and(Storage::disk('s3')->exists($media->media_path))->toBeTrue();
});

it('keeps an animated GIF with a poster when ffmpeg fails', function () {
    Process::fake(['*' => Process::result(errorOutput: 'no encoder', exitCode: 1)]);
    $bytes = processGifAnimated(400, 300);
    $media = processGifSeed($bytes);

    (new ProcessImage($media))->handle();
    $media->refresh();

    expect($media->mime)->toBe('image/gif')
        ->and($media->is_gifv)->toBeFalse()
        ->and(Storage::disk('s3')->get($media->media_path))->toBe($bytes)
        ->and($media->thumbnail_path)->toEndWith('/clip_thumb.webp')
        ->and($media->thumbnailUrl())->not->toContain('no-preview')
        ->and((new MediaTransformer)->transform($media)['type'])->toBe('image');

    Process::assertRanTimes(fn ($process) => true, 1);
});

it('leaves a still GIF as an image with a full frame poster', function () {
    Process::fake();
    $bytes = processGifStill(2400, 1200);
    $media = processGifSeed($bytes, 'still.gif');

    (new ProcessImage($media))->handle();
    $media->refresh();
    $poster = Storage::disk('s3')->get($media->thumbnail_path);

    expect($media->mime)->toBe('image/gif')
        ->and($media->is_gifv)->toBeFalse()
        ->and(Storage::disk('s3')->get($media->media_path))->toBe($bytes)
        ->and([$media->width, $media->height])->toEqual([2400, 1200])
        ->and(array_slice(getimagesizefromstring($poster), 0, 2))->toBe([1920, 960]);

    Process::assertNothingRan();
});

it('keeps a GIF that can not be decoded and still marks it processed', function () {
    $media = processGifSeed('GIF89a', 'broken.gif');

    (new ProcessImage($media))->handle();
    $media->refresh();

    expect($media->processed_at)->not->toBeNull()
        ->and($media->thumbnail_path)->toBeNull()
        ->and($media->is_gifv)->toBeFalse()
        ->and($media->mime)->toBe('image/gif');
});

it('converts a GIF that only lives on cloud storage', function () {
    processGifFfmpeg();
    Config::set('filesystems.default', 'local');
    Config::set('filesystems.cloud', 's3');
    Config::set('pixelfed.cloud_storage', true);

    $media = processGifSeed(processGifAnimated(120, 80), attributes: ['cdn_url' => 'https://cdn.test/clip.gif']);
    $gif = $media->media_path;
    $root = storage_path('app/'.dirname($gif));

    try {
        expect(is_file(storage_path('app/'.$gif)))->toBeFalse();

        (new ProcessImage($media, ImageProcessor::MODE_THUMBNAIL))->handle();
        $media->refresh();

        expect($media->is_gifv)->toBeTrue()
            ->and($media->cdn_url)->toBeNull()
            ->and(is_file(storage_path('app/'.$media->media_path)))->toBeTrue()
            ->and(is_file(storage_path('app/'.$media->thumbnail_path)))->toBeTrue()
            ->and(Storage::disk('s3')->exists($gif))->toBeFalse()
            ->and($media->url())->toEndWith('/clip.mp4');

        Bus::assertDispatched(MediaStoragePipeline::class);
    } finally {
        foreach (['clip.mp4', 'clip_thumb.webp', 'clip.gif'] as $file) {
            if (is_file($root.'/'.$file)) {
                unlink($root.'/'.$file);
            }
        }

        foreach ([$root, dirname($root), dirname($root, 2)] as $dir) {
            if (is_dir($dir) && count(scandir($dir)) === 2) {
                rmdir($dir);
            }
        }
    }
});

it('queues uploaded GIFs that have not been processed yet', function () {
    Bus::fake([MediaStoragePipeline::class, ProcessImage::class]);
    $gif = processGifStill(20, 20);
    $first = processGifSeed($gif, 'one.gif', ['status_id' => 101]);
    $skipped = processGifSeed($gif, 'two.gif', ['status_id' => 102, 'skip_optimize' => true]);
    processGifSeed($gif, 'done.gif', ['status_id' => 103, 'is_gifv' => false]);
    processGifSeed($gif, 'remote.gif', ['status_id' => 104, 'remote_media' => true]);
    processGifSeed($gif, 'draft.gif');
    processGifSeed('jpeg', 'photo.jpg', ['status_id' => 105, 'mime' => 'image/jpeg']);

    $this->artisan('media:gifs', ['--dry-run' => true])->expectsOutputToContain('2 GIFs to process.')->assertSuccessful();
    Bus::assertNotDispatched(ProcessImage::class);

    $this->artisan('media:gifs')->expectsOutputToContain('Queued 2 of 2 GIFs.')->assertSuccessful();

    Bus::assertDispatchedTimes(ProcessImage::class, 2);
    Bus::assertDispatched(ProcessImage::class, fn (ProcessImage $job) => $job->media->id === $first->id
        && $job->mode === ImageProcessor::MODE_THUMBNAIL
        && ! $job->keepOriginal);
    expect($skipped->fresh()->skip_optimize)->toBeFalse();
});

it('passes keep originals and the limit to the queued GIFs', function () {
    Bus::fake([MediaStoragePipeline::class, ProcessImage::class]);
    $gif = processGifStill(20, 20);
    processGifSeed($gif, 'one.gif', ['status_id' => 201]);
    processGifSeed($gif, 'two.gif', ['status_id' => 202]);

    $this->artisan('media:gifs', ['--keep-originals' => true, '--limit' => 1])->expectsOutputToContain('Queued 1 of 2 GIFs.')->assertSuccessful();

    Bus::assertDispatchedTimes(ProcessImage::class, 1);
    Bus::assertDispatched(ProcessImage::class, fn (ProcessImage $job) => $job->keepOriginal);
});

it('counts a converted GIF as a photo and keeps gifv in both APIs', function () {
    $media = processGifSeed('mp4', 'clip.mp4', ['mime' => 'video/mp4', 'is_gifv' => true, 'status_id' => 777]);
    MediaService::del(777);

    expect(StatusController::mimeTypeCheck([$media->statusMime()]))->toBe('photo')
        ->and(MediaService::get(777)[0]['type'])->toBe('gifv')
        ->and(MediaService::getMastodon(777)[0]['type'])->toBe('gifv')
        ->and(MediaService::activitypub(777)[0]['mediaType'])->toBe('video/mp4');
});
