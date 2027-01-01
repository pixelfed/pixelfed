<?php

namespace App\Services\Groups;

use App\Models\GroupMedia;
use App\Services\Klipy\KlipyMedia;
use App\Services\Media\AlbumVideos;
use App\Services\Media\ImageProcessor;
use App\Services\Media\ProcessedImage;
use App\Services\Media\VideoCompat;
use App\Services\Media\VideoFrame;
use App\Support\MemoryLimit;
use App\Util\Media\Blurhash;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GroupVideoService
{
    public const array TYPES = ['video/mp4'];

    public const array REMOTE_TYPES = ['video/mp4', 'video/webm'];

    public const int PROBE_TIMEOUT = 30;

    public const string UNPLAYABLE = "That video can't be played. Try a different file.";

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        $allowed = array_map('trim', explode(',', (string) config_cache('pixelfed.media_types')));

        return array_values(array_intersect(self::TYPES, $allowed));
    }

    public static function enabled(): bool
    {
        return self::types() !== [];
    }

    public static function limit(): int
    {
        return self::enabled() ? AlbumVideos::limit() : 0;
    }

    public static function limitMessage(): string
    {
        $limit = self::limit();

        return match (true) {
            $limit === 0 => "Videos can't be posted on this server.",
            $limit === 1 => 'A post can have one video.',
            default => 'A post can have up to '.$limit.' videos.',
        };
    }

    public static function accepts(UploadedFile $file): bool
    {
        return in_array($file->getMimeType(), self::TYPES, true);
    }

    public static function is(GroupMedia $media): bool
    {
        return str_starts_with((string) $media->mime, 'video/')
            && ! GroupGifService::isGifv($media)
            && ! KlipyMedia::is($media);
    }

    /**
     * @return array{poster?: string|null, duration?: float|null, convert?: bool}|null
     */
    public static function details(GroupMedia $media): ?array
    {
        return is_array($media->metadata) && is_array($media->metadata['video'] ?? null) ? $media->metadata['video'] : null;
    }

    public static function duration(GroupMedia $media): ?float
    {
        $duration = self::details($media)['duration'] ?? null;

        return is_numeric($duration) && (float) $duration > 0 ? (float) $duration : null;
    }

    public static function pending(GroupMedia $media): bool
    {
        return (bool) (self::details($media)['convert'] ?? false);
    }

    public static function playable(UploadedFile $file): bool
    {
        $probe = self::probe((string) $file->getRealPath());

        if ($probe === null) {
            return true;
        }

        return $probe !== false && VideoCompat::stream($probe['streams'], 'video') !== null;
    }

    public static function process(GroupMedia $media): void
    {
        $local = Storage::path($media->media_path);

        if (! is_file($local)) {
            return;
        }

        MemoryLimit::raise(config('pixelfed.memory_limit', '1024M'));

        $probe = self::probe($local);
        $streams = is_array($probe) ? $probe['streams'] : [];
        $video = VideoCompat::stream($streams, 'video');
        $details = [
            'poster' => null,
            'duration' => is_array($probe) ? $probe['duration'] : null,
            'convert' => (bool) config_cache('pixelfed.optimize_video') && $video !== null && ! VideoCompat::playsEverywhere($streams),
        ];

        $poster = self::poster($media, $local);

        if ($poster !== null) {
            $still = pathinfo($media->media_path, PATHINFO_DIRNAME).'/'.pathinfo($media->media_path, PATHINFO_FILENAME).'_thumb.webp';

            $media->thumbnail_url = self::publish($still, $poster->thumbnail);
            $media->thumbnail_generated = now();
            $media->width = $poster->width;
            $media->height = $poster->height;
            $media->blurhash = $poster->blurhash ?? Blurhash::DEFAULT_HASH;
            $details['poster'] = $still;
        } elseif ($video !== null && is_numeric($video['width'] ?? null) && is_numeric($video['height'] ?? null)) {
            $media->width = (int) $video['width'];
            $media->height = (int) $video['height'];
        }

        $media->metadata = array_merge(is_array($media->metadata) ? $media->metadata : [], ['video' => $details]);
        $media->save();
    }

    public static function convert(GroupMedia $media): bool
    {
        if (! self::pending($media)) {
            return false;
        }

        $size = VideoCompat::convert(Storage::path($media->media_path));

        if ($size !== null) {
            $media->size = $size;
        }

        self::settle($media);

        return $size !== null;
    }

    public static function settle(GroupMedia $media): void
    {
        $details = self::details($media) ?? [];
        $details['convert'] = false;

        $media->metadata = array_merge(is_array($media->metadata) ? $media->metadata : [], ['video' => $details]);
        $media->save();
    }

    public static function purge(GroupMedia $media): void
    {
        $poster = self::details($media)['poster'] ?? null;

        if (! is_string($poster) || $poster === '') {
            return;
        }

        $disks = [Storage::disk()];

        if ((bool) config_cache('pixelfed.cloud_storage')) {
            $disks[] = Storage::disk(config('filesystems.cloud'));
        }

        foreach ($disks as $disk) {
            if ($disk->exists($poster)) {
                $disk->delete($poster);
            }
        }
    }

    protected static function poster(GroupMedia $media, string $path): ?ProcessedImage
    {
        try {
            $frame = VideoFrame::grab($path);

            return $frame === null ? null : ImageProcessor::make()->posterFromBinary($frame);
        } catch (Throwable $e) {
            Log::warning(sprintf('GroupVideoService: no poster for group media %s [%s]: %s', $media->id, $e::class, $e->getMessage()));

            return null;
        }
    }

    protected static function publish(string $path, string $bytes): string
    {
        /** @var FilesystemAdapter $disk */
        $disk = (bool) config_cache('pixelfed.cloud_storage') ? Storage::disk(config('filesystems.cloud')) : Storage::disk();
        $disk->put($path, $bytes, 'public');

        return $disk->url($path);
    }

    /**
     * @return array{streams: list<array<string, mixed>>, duration: float|null}|false|null
     */
    protected static function probe(string $path): array|false|null
    {
        try {
            $result = Process::timeout(self::PROBE_TIMEOUT)->run([
                VideoCompat::ffprobe(),
                '-v', 'error',
                '-show_entries', 'format=duration:stream=index,codec_type,codec_name,profile,pix_fmt,width,height:stream_disposition=attached_pic',
                '-of', 'json',
                $path,
            ]);
        } catch (Throwable) {
            return null;
        }

        if (! $result->successful()) {
            return in_array($result->exitCode(), [126, 127], true) ? null : false;
        }

        $data = json_decode($result->output(), true);

        if (! is_array($data)) {
            return false;
        }

        $duration = is_array($data['format'] ?? null) ? ($data['format']['duration'] ?? null) : null;

        return [
            'streams' => array_values(array_filter(is_array($data['streams'] ?? null) ? $data['streams'] : [], 'is_array')),
            'duration' => is_numeric($duration) && (float) $duration > 0 ? round((float) $duration, 2) : null,
        ];
    }
}
