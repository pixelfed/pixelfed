<?php

namespace App\Console\Commands\Internal;

use App\Services\StoryIndexService;
use Illuminate\Console\Command;

class StoryRepairIndex extends Command
{
    protected $signature = 'story:repair-index
        {--full : Rebuild the whole story index from the database instead of repairing only what is missing}';

    protected $description = 'Add live stories that are missing from the Redis story index back to it.';

    public function handle(StoryIndexService $index): int
    {
        if (! (bool) config_cache('instance.stories.enabled')) {
            return self::SUCCESS;
        }

        if ($this->option('full')) {
            $result = $index->rebuildIndex();
            $this->line($result['message']);

            if (isset($result['stats'])) {
                $this->line(sprintf('Indexed %d stories, %d errors.', $result['stats']['indexed'], $result['stats']['errors']));
            }

            return $result['status'] === 'success' ? self::SUCCESS : self::FAILURE;
        }

        $stats = $index->reconcile();

        if ($this->output->isVerbose() || $stats['authors'] > 0 || $stats['cleared'] > 0) {
            $this->line(sprintf(
                'Checked %d live stories. Repaired %d authors (%d stories) and cleared %d stale authors.',
                $stats['checked'],
                $stats['authors'],
                $stats['indexed'],
                $stats['cleared'],
            ));
        }

        return self::SUCCESS;
    }
}
