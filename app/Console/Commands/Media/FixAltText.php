<?php

namespace App\Console\Commands\Media;

use App\Models\Media;
use App\Services\MediaService;
use App\Services\StatusService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class FixAltText extends Command
{
    protected $signature = 'media:fix-alt-text
        {--dry-run : Count the alt text without changing it}';

    protected $description = 'Turn &amp;, &lt; and &gt; in saved alt text back into &, < and >.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $fixed = 0;

        Media::query()
            ->select(['id', 'status_id', 'caption'])
            ->where(fn (Builder $query) => $query
                ->where('caption', 'like', '%&amp;%')
                ->orWhere('caption', 'like', '%&lt;%')
                ->orWhere('caption', 'like', '%&gt;%'))
            ->chunkById(500, function (Collection $rows) use ($dry, &$fixed) {
                foreach ($rows as $media) {
                    if (! $this->escaped($media->caption)) {
                        continue;
                    }

                    $fixed++;

                    if (! $dry) {
                        $this->fix($media);
                    }
                }
            });

        $this->info($dry ? "{$fixed} photos and videos have alt text to fix." : "Fixed the alt text of {$fixed} photos and videos.");

        return self::SUCCESS;
    }

    protected function escaped(string $caption): bool
    {
        return ! str_contains(str_replace(['&amp;', '&lt;', '&gt;'], '', $caption), '&');
    }

    protected function fix(Media $media): void
    {
        Media::query()->whereKey($media->id)->toBase()->update([
            'caption' => htmlspecialchars_decode($media->caption, ENT_NOQUOTES),
        ]);

        if ($media->status_id) {
            MediaService::del($media->status_id);
            StatusService::del($media->status_id);
        }
    }
}
