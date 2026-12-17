<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Intervention\Gif\Decoder;
use Throwable;

class GifVideo
{
    public const string BACKGROUND = 'ffffff';

    public const int MAX_SIZE = 1920;

    public const int TIMEOUT = 240;

    public static function binary(): string
    {
        $binary = config('laravel-ffmpeg.ffmpeg.binaries');

        return is_string($binary) && $binary !== '' ? $binary : 'ffmpeg';
    }

    public static function animated(string $path): bool
    {
        try {
            return Decoder::decode($path)->isAnimated();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    public static function arguments(string $source, string $video, string $poster): array
    {
        $size = self::MAX_SIZE;
        $filter = implode(';', [
            "[0:v]scale=w='min({$size},iw)':h='min({$size},ih)':force_original_aspect_ratio=decrease,"
                ."crop='trunc(iw/2)*2':'trunc(ih/2)*2',format=yuva444p,split[a][b]",
            '[a]drawbox=c=0x'.self::BACKGROUND.'@1:replace=1:t=fill[bg]',
            '[bg][b]overlay=format=auto,split[c][d]',
            '[c]format=yuv420p[v]',
            '[d]format=rgb24[p]',
        ]);

        return [
            self::binary(),
            '-hide_banner',
            '-loglevel', 'error',
            '-nostdin',
            '-y',
            '-i', $source,
            '-filter_complex', $filter,
            '-map', '[v]',
            '-an',
            '-sn',
            '-map_metadata', '-1',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '23',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            '-f', 'mp4',
            $video,
            '-map', '[p]',
            '-frames:v', '1',
            '-update', '1',
            '-c:v', 'png',
            '-f', 'image2',
            $poster,
        ];
    }

    /**
     * @return list<string>
     */
    public static function webpArguments(string $source, string $target): array
    {
        $size = self::MAX_SIZE;

        return [
            self::binary(),
            '-hide_banner',
            '-loglevel', 'error',
            '-nostdin',
            '-y',
            '-i', $source,
            '-vf', "scale=w='min({$size},iw)':h='min({$size},ih)':force_original_aspect_ratio=decrease",
            '-an',
            '-sn',
            '-map_metadata', '-1',
            '-c:v', 'libwebp_anim',
            '-lossless', '0',
            '-quality', '75',
            '-loop', '0',
            '-pix_fmt', 'yuva420p',
            '-f', 'webp',
            $target,
        ];
    }

    public static function webp(string $source): ?string
    {
        $target = tempnam(sys_get_temp_dir(), 'pf_gifw_');

        if ($target === false) {
            return null;
        }

        try {
            $result = Process::timeout(self::TIMEOUT)->run(self::webpArguments($source, $target));

            if (! $result->successful()) {
                Log::warning('GifVideo: ffmpeg could not make an animated WebP: '.trim($result->errorOutput()));

                return null;
            }

            $bytes = file_get_contents($target);

            return is_string($bytes) && str_starts_with($bytes, 'RIFF') ? $bytes : null;
        } catch (Throwable $e) {
            Log::warning('GifVideo: ffmpeg could not make an animated WebP ['.$e::class.']: '.$e->getMessage());

            return null;
        } finally {
            if (is_file($target)) {
                unlink($target);
            }
        }
    }

    /**
     * @return array{video: string, poster: string|null}|null
     */
    public static function convert(string $source): ?array
    {
        $video = tempnam(sys_get_temp_dir(), 'pf_gifv_');
        $poster = tempnam(sys_get_temp_dir(), 'pf_gifp_');

        try {
            if ($video === false || $poster === false) {
                return null;
            }

            $result = Process::timeout(self::TIMEOUT)->run(self::arguments($source, $video, $poster));

            if (! $result->successful()) {
                Log::warning('GifVideo: ffmpeg could not convert a GIF: '.trim($result->errorOutput()));

                return null;
            }

            $bytes = file_get_contents($video);
            $still = file_get_contents($poster);

            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            return ['video' => $bytes, 'poster' => is_string($still) && $still !== '' ? $still : null];
        } catch (Throwable $e) {
            Log::warning('GifVideo: ffmpeg could not convert a GIF ['.$e::class.']: '.$e->getMessage());

            return null;
        } finally {
            foreach ([$video, $poster] as $file) {
                if (is_string($file) && is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
