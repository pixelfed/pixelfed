<?php

use App\Models\Media;

function thumbMedia(array $attrs): Media
{
    return (new Media)->forceFill(array_merge([
        'remote_media' => false,
        'media_path' => 'public/m/_v2/1/clip.mp4',
        'thumbnail_path' => null,
        'thumbnail_url' => null,
        'cdn_url' => null,
    ], $attrs));
}

it('does not use the video file as the thumbnail of a cloud video', function () {
    $media = thumbMedia(['mime' => 'video/mp4', 'cdn_url' => 'https://cdn.example/m/_v2/1/clip.mp4']);

    expect($media->thumbnailUrl())->toEndWith('/no-preview.png');
});

it('uses the thumbnail of a cloud video when it has one', function () {
    $media = thumbMedia([
        'mime' => 'video/mp4',
        'cdn_url' => 'https://cdn.example/m/_v2/1/clip.mp4',
        'thumbnail_path' => 'public/m/_v2/1/clip_thumb.jpeg',
        'thumbnail_url' => 'https://cdn.example/m/_v2/1/clip_thumb.jpeg',
    ]);

    expect($media->thumbnailUrl())->toBe('https://cdn.example/m/_v2/1/clip_thumb.jpeg');
});

it('still uses the cloud copy of an image without a thumbnail', function () {
    $media = thumbMedia([
        'mime' => 'image/webp',
        'media_path' => 'public/m/_v2/1/photo.webp',
        'cdn_url' => 'https://cdn.example/m/_v2/1/photo.webp',
    ]);

    expect($media->thumbnailUrl())->toBe('https://cdn.example/m/_v2/1/photo.webp');
});
