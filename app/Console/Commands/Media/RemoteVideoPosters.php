<?php

namespace App\Console\Commands\Media;

use App\Jobs\MediaPipeline\RemoteVideoPosterPipeline;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class RemoteVideoPosters extends Command
{
    protected $signature = 'media:remote-posters
        {--limit=0 : Most videos to queue this run, 0 for all}
        {--dry-run : Count the videos without queueing them}
        {--retry : Also queue videos that were tried before and still have no poster}';

    protected $description = 'Store a poster for remote videos that have none, from the post when it has one or from the first second of the video.';

    public function handle(): int
    {
        $query = Media::query()
            ->where('remote_media', true)
            ->where('mime', 'like', 'video/%')
            ->whereNull('thumbnail_path')
            ->whereNull('provider')
            ->when(! $this->option('retry'), fn ($query) => $query->whereNull('processed_at'))
            ->whereNotNull('status_id')
            ->whereNotNull('remote_url');

        $total = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("{$total} remote videos need a poster.");

            return self::SUCCESS;
        }

        $limit = max(0, (int) $this->option('limit'));
        $queued = 0;

        $query->chunkById(200, function (Collection $rows) use (&$queued, $limit) {
            /** @var Media $media */
            foreach ($rows as $media) {
                if ($limit > 0 && $queued >= $limit) {
                    return false;
                }

                RemoteVideoPosterPipeline::dispatch($media, lookup: true);
                $queued++;
            }

            return true;
        });

        $this->info("Queued {$queued} of {$total} remote videos.");

        return self::SUCCESS;
    }
}
