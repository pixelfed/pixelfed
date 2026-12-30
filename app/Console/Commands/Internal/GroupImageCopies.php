<?php

namespace App\Console\Commands\Internal;

use App\Services\Groups\GroupImageCopyService;
use Illuminate\Console\Command;

class GroupImageCopies extends Command
{
    protected $signature = 'app:group-image-copies {--limit=2000}';

    protected $description = 'Remove old copies of images from groups on other servers and pick up copies made before the copies table existed';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $adopted = 0;
        $removed = 0;

        while ($adopted < $limit && ($batch = GroupImageCopyService::adopt(min(500, $limit - $adopted))) > 0) {
            $adopted += $batch;
        }

        while ($removed < $limit && ($batch = GroupImageCopyService::expire(min(500, $limit - $removed))) > 0) {
            $removed += $batch;
        }

        $this->info("Picked up {$adopted} older copies and removed {$removed} copies.");

        return self::SUCCESS;
    }
}
