<?php

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use App\Services\Internal\SoftwareUpdateService;
use App\Services\WebUiBuildService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ComposerPostInstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:composer-post-install-command';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Post composer install/update housekeeping (refreshes the software update cache, syncs announcements and checks the web UI build)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            SoftwareUpdateService::get(true);
            $this->info('Software update cache refreshed.');
        } catch (\Throwable $e) {
            $this->warn('Could not refresh software update cache: '.$e->getMessage());
        }

        try {
            if (Schema::hasTable('announcements')) {
                $result = AnnouncementService::sync();
                foreach ($result['errors'] as $key => $error) {
                    $this->warn("Announcement {$key}: {$error}");
                }
                $this->info("Announcements synced: {$result['created']} created, {$result['updated']} updated, {$result['retired']} retired.");
            }
        } catch (\Throwable $e) {
            $this->warn('Could not sync announcements: '.$e->getMessage());
        }

        if (WebUiBuildService::builtAt() === null) {
            $this->warn('The web interface has not been built. Run npm ci and npm run build.');
        } elseif (WebUiBuildService::isStale()) {
            $this->warn('The web interface build is older than its source files. Run npm ci and npm run build.');
        }

        return Command::SUCCESS;
    }
}
