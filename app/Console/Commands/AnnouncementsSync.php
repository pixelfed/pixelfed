<?php

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use Illuminate\Console\Command;

class AnnouncementsSync extends Command
{
    protected $signature = 'announcements:sync {--file= : Read announcements from this file instead of resources/announcements/announcements.json}';

    protected $description = 'Load the announcements file into the database';

    public function handle(): int
    {
        $result = AnnouncementService::sync($this->option('file') ?: null);

        foreach ($result['errors'] as $key => $error) {
            $this->warn("{$key}: {$error}");
        }

        $this->info("Announcements: {$result['created']} created, {$result['updated']} updated, {$result['retired']} retired.");

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
