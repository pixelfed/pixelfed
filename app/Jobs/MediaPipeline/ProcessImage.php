<?php

namespace App\Jobs\MediaPipeline;

use App\Models\Media;
use App\Services\ContentCredentials\ContentCredentialService;
use App\Services\ContentCredentials\ManifestSummary;
use App\Services\Media\CameraDetails;
use App\Services\Media\GifVideo;
use App\Services\Media\ImageProcessor;
use App\Services\Media\ProcessedImage;
use App\Services\StatusService;
use App\Support\MemoryLimit;
use App\Util\Media\Blurhash;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessImage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const array ACCEPTED_MIMES = [
        'image/png',
        'image/jpeg',
        'image/jpg',
        'image/webp',
        'image/avif',
        'image/heic',
        'image/gif',
    ];

    public $tries = 3;

    public $backoff = [10, 60];

    public $uniqueFor = 3600;

    public $deleteWhenMissingModels = true;

    public function __construct(
        public Media $media,
        public string $mode = ImageProcessor::MODE_FULL,
        public bool $force = false,
        public bool $keepOriginal = false,
    ) {
        $this->onQueue('mmo');
    }

    public function uniqueId(): string
    {
        return implode(':', [$this->media->id, $this->mode, $this->force ? 'force' : 'auto']);
    }

    public function handle(): void
    {
        $media = $this->media;

        if (! $media->media_path || $media->remote_media || $media->skip_optimize) {
            return;
        }

        if ($this->mode === ImageProcessor::MODE_FULL && $media->processed_at && ! $this->force) {
            return;
        }

        if (! in_array($media->mime, self::ACCEPTED_MIMES, true)) {
            $this->complete($media);

            return;
        }

        $source = $this->localCopy($media, $media->mime === 'image/gif');

        if ($source === null) {
            Log::error("ProcessImage: media {$media->id} source file missing at {$media->media_path}, cannot process");
            $media->skip_optimize = true;
            $media->save();

            return;
        }

        [$path, $temporary, $fromCloud] = $source;

        try {
            $this->process($media, $path, $fromCloud);
        } finally {
            if ($temporary && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error(sprintf(
            'ProcessImage: media %s failed after retries [%s]: %s',
            $this->media->id,
            $e ? $e::class : 'unknown',
            $e?->getMessage() ?? ''
        ));

        $media = $this->media->fresh();

        if ($media && ! $media->processed_at) {
            $this->complete($media);
        }
    }

    protected function process(Media $media, string $path, bool $fromCloud = false): void
    {
        MemoryLimit::raise(config('pixelfed.memory_limit', '1024M'));

        if ($media->mime === 'image/gif') {
            $this->gif($media, $path, $fromCloud);

            return;
        }

        $full = $this->mode === ImageProcessor::MODE_FULL;
        $sourceMime = $media->mime;
        $sourceBytes = $full && ContentCredentialService::enabled() ? file_get_contents($path) : false;
        $credentials = is_string($sourceBytes) ? ContentCredentialService::inspect($media, $sourceBytes) : null;

        try {
            $processed = ImageProcessor::make()->process(
                $path,
                pathinfo($media->media_path, PATHINFO_EXTENSION) ?: 'jpg',
                $this->mode
            );
        } catch (Throwable $e) {
            Log::error(sprintf(
                'ProcessImage: media %s (%s) could not be processed, keeping the original [%s]: %s',
                $media->id,
                $media->mime,
                $e::class,
                $e->getMessage()
            ));

            $this->complete($media);

            return;
        }

        $disk = (string) config('filesystems.default');
        $previousMain = $media->media_path;
        $previousThumbnail = $media->thumbnail_path;
        $thumbnailPath = $this->derivativePath($previousMain, $processed->extension, true);
        $mainSize = (int) filesize($path);

        if ($processed->main !== null) {
            $mainPath = $this->derivativePath($previousMain, $processed->extension);
            $main = $this->sign($media, $processed, $mainPath, $credentials, $sourceBytes, $sourceMime);

            $this->put($disk, $mainPath, $main);

            $media->media_path = $mainPath;
            $media->mime = 'image/'.$processed->extension;
            $mainSize = strlen($main);
        }

        $this->put($disk, $thumbnailPath, $processed->thumbnail);

        if ($full) {
            $media->width = $processed->width;
            $media->height = $processed->height;
            $media->orientation = $processed->orientation;

            $stored = Media::query()->whereKey($media->id)->value('metadata');

            if (CameraDetails::enabled() && CameraDetails::read($stored)['source'] === null && ($camera = CameraDetails::fromFile($path)) !== null) {
                $media->metadata = CameraDetails::withSource($stored, $camera);
            }
        }

        $media->thumbnail_path = $thumbnailPath;
        $media->thumbnail_url = url(Storage::url($thumbnailPath));
        $media->blurhash = $processed->blurhash ?? Blurhash::DEFAULT_HASH;
        $media->palette = $processed->palette;
        $media->size = $mainSize + strlen($processed->thumbnail);
        $media->processed_at = now();
        $media->save();

        $this->deleteSuperseded($disk, $previousMain, $media->media_path);
        $this->deleteSuperseded($disk, $previousThumbnail, $thumbnailPath);
        $this->flushStatus($media);

        MediaStoragePipeline::dispatch($media);
    }

    protected function gif(Media $media, string $path, bool $fromCloud): void
    {
        $processor = ImageProcessor::make();
        $clip = GifVideo::animated($path) ? GifVideo::convert($path) : null;

        try {
            $processed = $clip !== null && $clip['poster'] !== null
                ? $processor->posterFromBinary($clip['poster'])
                : $processor->poster($path);
        } catch (Throwable $e) {
            Log::error(sprintf(
                'ProcessImage: no poster for GIF media %s, keeping the original [%s]: %s',
                $media->id,
                $e::class,
                $e->getMessage()
            ));

            $media->is_gifv = false;
            $this->complete($media, ! $fromCloud);

            return;
        }

        $disk = (string) config('filesystems.default');
        $replicated = $this->replicated($media, $disk);
        $previousMain = $media->media_path;
        $previousThumbnail = $media->thumbnail_path;
        $thumbnailPath = $this->derivativePath($previousMain, $processed->extension, true);
        $mainSize = (int) filesize($path);
        $video = $clip['video'] ?? null;

        if ($video !== null) {
            $mainPath = $this->derivativePath($previousMain, 'mp4');
            $this->put($disk, $mainPath, $video);

            $media->media_path = $mainPath;
            $media->mime = 'video/mp4';
            $media->cdn_url = null;
            $media->optimized_url = null;
            $mainSize = strlen($video);
        } elseif ($fromCloud) {
            $this->put($disk, $previousMain, (string) file_get_contents($path));
        }

        $this->put($disk, $thumbnailPath, $processed->thumbnail);

        $media->is_gifv = $video !== null;
        $media->width = $processed->width;
        $media->height = $processed->height;
        $media->orientation = $processed->orientation;
        $media->thumbnail_path = $thumbnailPath;
        $media->thumbnail_url = url(Storage::url($thumbnailPath));
        $media->blurhash = $processed->blurhash ?? Blurhash::DEFAULT_HASH;
        $media->palette = $processed->palette;
        $media->size = $mainSize + strlen($processed->thumbnail);
        $media->processed_at = now();
        $media->save();

        if (! $this->keepOriginal) {
            $this->deleteSuperseded($disk, $previousMain, $media->media_path);
        }

        $this->deleteSuperseded($disk, $previousThumbnail, $thumbnailPath);

        if ($replicated) {
            $cloud = (string) config('filesystems.cloud');

            if (! $this->keepOriginal) {
                $this->deleteSuperseded($cloud, $previousMain, $media->media_path);
            }

            $this->deleteSuperseded($cloud, $previousThumbnail, $thumbnailPath);
        }

        $this->flushStatus($media);

        MediaStoragePipeline::dispatch($media);
    }

    protected function sign(
        Media $media,
        ProcessedImage $processed,
        string $mainPath,
        ?ManifestSummary $credentials,
        string|false $sourceBytes,
        string $sourceMime,
    ): string {
        $main = (string) $processed->main;

        if (! is_string($sourceBytes)) {
            return $main;
        }

        return ContentCredentialService::signDerivative(
            $media,
            $credentials,
            $main,
            $processed->mime(),
            basename($mainPath),
            $sourceBytes,
            $sourceMime,
            $processed->resized(),
        ) ?? $main;
    }

    protected function complete(Media $media, bool $store = true): void
    {
        $media->processed_at = now();
        $media->save();

        if ($store) {
            MediaStoragePipeline::dispatch($media);
        }
    }

    protected function replicated(Media $media, string $disk): bool
    {
        return $disk === 'local' && (bool) $media->cdn_url && (bool) config_cache('pixelfed.cloud_storage');
    }

    /**
     * @return array{0: string, 1: bool, 2: bool}|null
     */
    protected function localCopy(Media $media, bool $cloud = false): ?array
    {
        $disk = (string) config('filesystems.default');

        if ($disk === 'local') {
            $path = storage_path('app/'.$media->media_path);

            if (is_file($path)) {
                return [$path, false, false];
            }

            if (! $cloud || ! $this->replicated($media, $disk)) {
                return null;
            }

            $copy = $this->download((string) config('filesystems.cloud'), $media->media_path);

            return $copy === null ? null : [$copy, true, true];
        }

        $copy = $this->download($disk, $media->media_path);

        return $copy === null ? null : [$copy, true, false];
    }

    protected function download(string $disk, string $file): ?string
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($file)) {
            return null;
        }

        $stream = $storage->readStream($file);

        if (! is_resource($stream)) {
            throw new RuntimeException("ProcessImage: could not read {$file} from the {$disk} disk");
        }

        $path = tempnam(sys_get_temp_dir(), 'pf_img_');
        $target = $path === false ? false : fopen($path, 'wb');

        if ($path === false || $target === false) {
            fclose($stream);

            throw new RuntimeException('ProcessImage: could not create a temporary file');
        }

        stream_copy_to_stream($stream, $target);
        fclose($stream);
        fclose($target);

        return $path;
    }

    protected function put(string $disk, string $path, string $bytes): void
    {
        $written = $disk === 'local'
            ? $this->putLocal(storage_path('app/'.$path), $bytes)
            : Storage::disk($disk)->put($path, $bytes);

        if (! $written) {
            throw new RuntimeException("ProcessImage: could not write {$path} to the {$disk} disk");
        }
    }

    protected function putLocal(string $path, string $bytes): bool
    {
        $dir = dirname($path);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        return file_put_contents($path, $bytes) !== false;
    }

    protected function derivativePath(string $path, string $extension, bool $thumbnail = false): string
    {
        $info = pathinfo($path);
        $dir = isset($info['dirname']) && $info['dirname'] !== '.' ? $info['dirname'].'/' : '';

        return $dir.$info['filename'].($thumbnail ? '_thumb' : '').'.'.$extension;
    }

    protected function deleteSuperseded(string $disk, ?string $previous, ?string $current): void
    {
        if (! $previous || $previous === $current) {
            return;
        }

        try {
            if ($disk === 'local') {
                $full = storage_path('app/'.$previous);

                if (is_file($full)) {
                    unlink($full);
                }

                return;
            }

            $storage = Storage::disk($disk);

            if ($storage->exists($previous)) {
                $storage->delete($previous);
            }
        } catch (Throwable $e) {
            Log::warning("ProcessImage: could not remove superseded file {$previous}: ".$e->getMessage());
        }
    }

    protected function flushStatus(Media $media): void
    {
        if (! $media->status_id) {
            return;
        }

        Cache::forget('status:transformer:media:attachments:'.$media->status_id);
        Cache::forget('status:thumb:'.$media->status_id);
        Cache::forget('pf:status:ap:v1:sid:'.$media->status_id);
        StatusService::del($media->status_id);
    }
}
