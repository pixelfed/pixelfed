<?php

namespace App\Console\Commands\Media;

use App\Models\GroupMedia;
use App\Services\Groups\GroupPhotoService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class GroupPhotosWebp extends Command
{
    protected $signature = 'groups:photos-webp
        {--limit=0 : Most photos to convert this run, 0 for all}
        {--start-id=0 : Only look at group media with an id above this one}
        {--keep-originals : Keep each original file after it is converted, so links other servers already have keep working}
        {--dry-run : Count the photos without converting them}';

    protected $description = 'Convert photos uploaded to local groups to WebP, at most 2048 pixels on the long edge.';

    public function handle(): int
    {
        $query = GroupMedia::query()
            ->whereIn('mime', GroupPhotoService::TYPES)
            ->where('media_path', 'like', 'public/%')
            ->whereNull('url')
            ->where('id', '>', max(0, (int) $this->option('start-id')));

        $limit = max(0, (int) $this->option('limit'));
        $keep = (bool) $this->option('keep-originals');
        $dry = (bool) $this->option('dry-run');
        $counts = array_fill_keys([GroupPhotoService::CONVERTED, GroupPhotoService::SKIPPED, GroupPhotoService::MISSING, GroupPhotoService::FAILED], 0);
        $eligible = 0;
        $before = 0;
        $after = 0;
        $last = 0;

        $query->chunkById(100, function (Collection $rows) use (&$counts, &$eligible, &$before, &$after, &$last, $limit, $keep, $dry) {
            /** @var GroupMedia $media */
            foreach ($rows as $media) {
                if ($limit > 0 && $eligible >= $limit) {
                    return false;
                }

                $last = (int) $media->id;

                if (! GroupPhotoService::eligible($media)) {
                    continue;
                }

                $eligible++;

                if ($dry) {
                    continue;
                }

                $size = (int) $media->size;
                $outcome = GroupPhotoService::convertStored($media, $keep);
                $counts[$outcome]++;

                if ($outcome === GroupPhotoService::CONVERTED) {
                    $before += $size;
                    $after += (int) $media->size;
                }

                if ($this->output->isVerbose()) {
                    $this->line("{$media->id}: {$outcome}");
                }
            }

            return true;
        });

        if ($dry) {
            $this->info($eligible.' '.Str::plural('group photo', $eligible).' to convert.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Converted %d, skipped %d, missing %d, failed %d. %s before, %s after.',
            $counts[GroupPhotoService::CONVERTED],
            $counts[GroupPhotoService::SKIPPED],
            $counts[GroupPhotoService::MISSING],
            $counts[GroupPhotoService::FAILED],
            $this->bytes($before),
            $this->bytes($after),
        ));

        if ($last > 0) {
            $this->line("Last id checked: {$last}. Pass --start-id={$last} to pick up from here.");
        }

        return $counts[GroupPhotoService::FAILED] > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return round($size, 1).' '.$units[$unit];
    }
}
