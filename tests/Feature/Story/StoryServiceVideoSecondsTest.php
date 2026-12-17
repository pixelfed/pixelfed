<?php

use App\Services\StoryService;
use Illuminate\Http\UploadedFile;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

// Fakes the opened upload: probe() reports $duration, or throws when $duration is an exception.
function fakeStoryProbe(float|Throwable|null $duration): void
{
    $probe = Mockery::mock();
    $probe->shouldReceive('duration')->andReturnUsing(function () use ($duration) {
        if ($duration instanceof Throwable) {
            throw $duration;
        }

        return $duration;
    });

    $opened = Mockery::mock();
    $opened->shouldReceive('probe')->andReturn($probe);

    $spy = Mockery::mock();
    $spy->shouldReceive('open')->with(Mockery::type(UploadedFile::class))->andReturn($opened);
    FFMpeg::swap($spy);
}

it('reads the duration of an uploaded video from the probe', function () {
    fakeStoryProbe(12.5);

    expect(StoryService::videoSeconds(UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')))->toBe(12.5);
});

it('returns null when the duration is unknown', function () {
    fakeStoryProbe(null);

    expect(StoryService::videoSeconds(UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')))->toBeNull();
});

it('returns null when probing fails', function () {
    fakeStoryProbe(new RuntimeException('ffprobe failed'));

    expect(StoryService::videoSeconds(UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')))->toBeNull();
});

it('flags a video longer than the configured maximum', function () {
    $max = StoryService::maxVideoSeconds();
    $file = UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4');

    fakeStoryProbe((float) ($max + 5));
    expect(StoryService::videoTooLong($file))->toBeTrue();

    fakeStoryProbe((float) $max);
    expect(StoryService::videoTooLong($file))->toBeFalse();

    fakeStoryProbe(null);
    expect(StoryService::videoTooLong($file))->toBeFalse();
});
