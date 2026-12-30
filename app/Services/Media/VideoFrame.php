<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Process;
use Throwable;

class VideoFrame
{
    public const int TIMEOUT = 60;

    public const int SEEK_SECOND = 1;

    public const float DECODE_MARGIN = 0.25;

    public const int LEAD_PACKETS = 16;

    public static function probeBinary(): string
    {
        $binary = config('laravel-ffmpeg.ffprobe.binaries');

        return is_string($binary) && $binary !== '' ? $binary : 'ffprobe';
    }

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

    /**
     * @return list<string>
     */
    public static function probeArguments(string $source): array
    {
        return [
            self::probeBinary(),
            '-v', 'error',
            '-select_streams', 'v:0',
            '-show_entries', 'packet=dts_time,pos,size',
            '-read_intervals', '%+'.(self::SEEK_SECOND + 1),
            '-of', 'json',
            $source,
        ];
    }

    public static function grab(string $source, ?int $within = null): ?string
    {
        $seconds = [self::SEEK_SECOND, null];

        if ($within !== null) {
            $packets = self::packets($source);

            if ($packets === null) {
                return null;
            }

            $seconds = array_values(array_filter($seconds, fn (?int $second) => self::covered($packets, $second, $within)));
        }

        foreach ($seconds as $second) {
            $frame = self::run($source, $second);

            if ($frame !== null) {
                return $frame;
            }
        }

        return null;
    }

    /**
     * @param  list<array{dts:float,end:int}>  $packets
     */
    public static function covered(array $packets, ?int $second, int $within): bool
    {
        if ($packets === []) {
            return false;
        }

        $first = $packets[0]['dts'];
        $until = $second === null ? $first : $first + $second + self::DECODE_MARGIN;

        foreach ($packets as $index => $packet) {
            if ($packet['dts'] > $until && $index >= self::LEAD_PACKETS) {
                return true;
            }

            if ($packet['end'] > $within) {
                return false;
            }
        }

        return $second === null || end($packets)['dts'] >= $until;
    }

    /**
     * @return list<array{dts:float,end:int}>|null
     */
    public static function packets(string $source): ?array
    {
        try {
            $result = Process::timeout(self::TIMEOUT)->run(self::probeArguments($source));
        } catch (Throwable) {
            return null;
        }

        if (! $result->successful()) {
            return null;
        }

        $data = json_decode($result->output(), true);

        if (! is_array($data) || ! is_array($data['packets'] ?? null)) {
            return null;
        }

        $packets = [];

        foreach ($data['packets'] as $packet) {
            if (! is_array($packet) || ! is_numeric($packet['dts_time'] ?? null) || ! is_numeric($packet['pos'] ?? null) || ! is_numeric($packet['size'] ?? null)) {
                continue;
            }

            $packets[] = [
                'dts' => (float) $packet['dts_time'],
                'end' => (int) $packet['pos'] + (int) $packet['size'],
            ];
        }

        return $packets;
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
