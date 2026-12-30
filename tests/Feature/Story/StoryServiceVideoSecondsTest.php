<?php

use App\Services\StoryService;
use Illuminate\Http\UploadedFile;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

// Describes the upload's probe result: a duration, no duration, or a probe failure.
function fakeStoryProbe(float|Throwable|null $duration): void
{
    $media = match (true) {
        $duration instanceof Throwable => FFMpeg::failure(),
        $duration === null => FFMpeg::metadata(['streams' => [], 'format' => ['format_name' => 'mov,mp4,m4a,3gp,3g2,mj2']]),
        default => FFMpeg::video(duration: $duration),
    };

    FFMpeg::fake(['*' => $media]);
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
