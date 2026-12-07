<?php

namespace App\Console\Commands\Media;

use App\Jobs\MediaPipeline\ProcessImage;
use App\Models\Media;
use App\Services\Media\ImageProcessor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class ProcessGifs extends Command
{
    protected $signature = 'media:gifs
        {--limit=0 : Most GIFs to queue this run, 0 for all}
        {--keep-originals : Keep each GIF file after it becomes an MP4, so copies other servers link to keep working}
        {--dry-run : Count the GIFs without queueing them}';

    protected $description = 'Turn uploaded animated GIFs into looping MP4s and give every uploaded GIF a still poster.';

    public function handle(): int
    {
        $query = Media::query()
            ->where('mime', 'image/gif')
            ->whereNull('is_gifv')
            ->whereNotNull('media_path')
            ->whereNotNull('status_id')
            ->where(fn ($q) => $q->whereNull('remote_media')->orWhere('remote_media', false));

        $total = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("{$total} GIFs to process.");

            return self::SUCCESS;
        }

        $limit = max(0, (int) $this->option('limit'));
        $keep = (bool) $this->option('keep-originals');
        $queued = 0;

        $query->chunkById(200, function (Collection $rows) use (&$queued, $limit, $keep) {
            /** @var Media $media */
            foreach ($rows as $media) {
                if ($limit > 0 && $queued >= $limit) {
                    return false;
                }

                if ($media->skip_optimize) {
                    $media->skip_optimize = false;
                    $media->saveQuietly();
                }

                ProcessImage::dispatch($media, ImageProcessor::MODE_THUMBNAIL, keepOriginal: $keep);
                $queued++;
            }

            return true;
        });

        $this->info("Queued {$queued} of {$total} GIFs.");

        return self::SUCCESS;
    }
}
