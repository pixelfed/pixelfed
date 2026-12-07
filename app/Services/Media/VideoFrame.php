<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Process;
use Throwable;

class VideoFrame
{
    public const int TIMEOUT = 60;

    /**
     * @return list<string>
     */
    public static function arguments(string $source, string $target, ?int $second = null): array
    {
        return [
            GifVideo::binary(),
            '-hide_banner',
            '-loglevel', 'error',
            '-nostdin',
            '-y',
            ...($second !== null ? ['-ss', (string) $second] : []),
            '-i', $source,
            '-frames:v', '1',
            '-an',
            '-update', '1',
            '-c:v', 'png',
            '-f', 'image2',
            $target,
        ];
    }

    public static function grab(string $source): ?string
    {
        foreach ([1, null] as $second) {
            $frame = self::run($source, $second);

            if ($frame !== null) {
                return $frame;
            }
        }

        return null;
    }

    protected static function run(string $source, ?int $second): ?string
    {
        $target = tempnam(sys_get_temp_dir(), 'pf_frame_');

        if ($target === false) {
            return null;
        }

        try {
            $result = Process::timeout(self::TIMEOUT)->run(self::arguments($source, $target, $second));

            if (! $result->successful()) {
                return null;
            }

            $bytes = file_get_contents($target);

            return is_string($bytes) && $bytes !== '' ? $bytes : null;
        } catch (Throwable) {
            return null;
        } finally {
            if (is_file($target)) {
                unlink($target);
            }
        }
    }
}
