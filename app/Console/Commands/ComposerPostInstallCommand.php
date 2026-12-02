<?php

namespace App\Console\Commands;

use App\Services\Internal\SoftwareUpdateService;
use App\Services\WebUiBuildService;
use Illuminate\Console\Command;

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
    protected $description = 'Post composer install/update housekeeping (refreshes the software update cache and checks the web UI build)';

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

        if (WebUiBuildService::builtAt() === null) {
            $this->warn('The web interface has not been built. Run npm ci and npm run build.');
        } elseif (WebUiBuildService::isStale()) {
            $this->warn('The web interface build is older than its source files. Run npm ci and npm run build.');
        }

        return Command::SUCCESS;
    }
}
