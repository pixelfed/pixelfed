<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Services\UserStorageService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

class VideoCompat
{
    public const int TIMEOUT = 240;

    public const int PROBE_TIMEOUT = 30;

    public const int SHORT_SIDE = 1080;

    public const array VIDEO_PROFILES = ['Baseline', 'Constrained Baseline', 'Main', 'Extended', 'High'];

    public const array PIXEL_FORMATS = ['yuv420p', 'yuvj420p'];

    public const array AUDIO_CODECS = ['aac', 'mp3', 'opus'];

    public static function ffprobe(): string
    {
        $binary = config('laravel-ffmpeg.ffprobe.binaries');

        return is_string($binary) && $binary !== '' ? $binary : 'ffprobe';
    }

    public static function probeArguments(string $path): array
    {
        return [
            self::ffprobe(),
            '-v', 'error',
            '-show_entries', 'stream=index,codec_type,codec_name,profile,pix_fmt:stream_disposition=attached_pic',
            '-of', 'json',
            $path,
        ];
    }

    public static function probe(string $path): ?array
    {
        $result = Process::timeout(self::PROBE_TIMEOUT)->run(self::probeArguments($path));

        if (! $result->successful()) {
            return null;
        }

        $data = json_decode($result->output(), true);

        return is_array($data['streams'] ?? null) ? array_values(array_filter($data['streams'], 'is_array')) : null;
    }

    public static function stream(array $streams, string $type): ?array
    {
        foreach ($streams as $stream) {
            if (($stream['codec_type'] ?? null) === $type && empty($stream['disposition']['attached_pic'])) {
                return $stream;
            }
        }

        return null;
    }

    public static function playsEverywhere(array $streams): bool
    {
        $video = self::stream($streams, 'video');

        if ($video === null) {
            return true;
        }

        if (($video['codec_name'] ?? null) !== 'h264') {
            return false;
        }

        if (isset($video['profile']) && ! in_array($video['profile'], self::VIDEO_PROFILES, true)) {
            return false;
        }

        if (isset($video['pix_fmt']) && ! in_array($video['pix_fmt'], self::PIXEL_FORMATS, true)) {
            return false;
        }

        $audio = self::stream($streams, 'audio');

        return $audio === null || in_array($audio['codec_name'] ?? null, self::AUDIO_CODECS, true);
    }

    public static function arguments(string $source, string $target, array $streams): array
    {
        $video = self::stream($streams, 'video');
        $audio = self::stream($streams, 'audio');
        $size = self::SHORT_SIDE;
        $filter = "scale=w='if(gte(iw,ih),-2,trunc(min({$size},iw)/2)*2)':h='if(gte(iw,ih),trunc(min({$size},ih)/2)*2,-2)',format=yuv420p";

        $audioArguments = match (true) {
            $audio === null => ['-an'],
            in_array($audio['codec_name'] ?? null, self::AUDIO_CODECS, true) => ['-map', '0:'.(int) $audio['index'], '-c:a', 'copy'],
            default => ['-map', '0:'.(int) $audio['index'], '-c:a', 'aac', '-b:a', '128k', '-ac', '2'],
        };

        return [
            GifVideo::binary(),
            '-hide_banner',
            '-loglevel', 'error',
            '-nostdin',
            '-y',
            '-i', $source,
            '-map', '0:'.(int) ($video['index'] ?? 0),
            ...$audioArguments,
            '-sn',
            '-dn',
            '-map_metadata', '-1',
            '-map_chapters', '-1',
            '-vf', $filter,
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '23',
            '-profile:v', 'high',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            '-f', 'mp4',
            $target,
        ];
    }

    public static function convert(string $path): ?int
    {
        if (! is_file($path)) {
            return null;
        }

        $target = $path.'.'.Str::lower(Str::random(10)).'.mp4';

        try {
            $streams = self::probe($path);

            if ($streams === null || self::stream($streams, 'video') === null || self::playsEverywhere($streams)) {
                return null;
            }

            $result = Process::timeout(self::TIMEOUT)->run(self::arguments($path, $target, $streams));

            if (! $result->successful()) {
                Log::warning('VideoCompat: ffmpeg could not convert a video: '.trim($result->errorOutput()));

                return null;
            }

            $converted = self::probe($target);

            if ($converted === null || ! self::playsEverywhere($converted) || ! filesize($target)) {
                return null;
            }

            if (! rename($target, $path)) {
                return null;
            }

            clearstatcache(true, $path);

            return (int) filesize($path);
        } catch (Throwable $e) {
            Log::warning('VideoCompat: could not convert a video ['.$e::class.']: '.$e->getMessage());

            return null;
        } finally {
            if (is_file($target)) {
                unlink($target);
            }
        }
    }

    public static function apply(Media $media): bool
    {
        if ($media->mime !== 'video/mp4' || ! $media->media_path || $media->remote_media) {
            return false;
        }

        $before = (int) $media->size;
        $after = self::convert(storage_path('app/'.$media->media_path));

        if ($after === null) {
            return false;
        }

        $media->size = $after;
        $media->save();

        if ($media->user_id && $after !== $before) {
            $after > $before
                ? UserStorageService::increaseStorageUsed($media->user_id, $after - $before)
                : UserStorageService::decrementStorageUsed($media->user_id, $before - $after);
        }

        return true;
    }
}
