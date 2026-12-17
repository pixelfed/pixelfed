<?php

namespace App\Console\Commands;

use App\Jobs\ProfilePipeline\VerifyProfileLinks;
use App\Models\Profile;
use App\Models\ProfileField;
use App\Services\ProfileFieldService;
use Illuminate\Console\Command;

class ProfileLinksRecheck extends Command
{
    protected $signature = 'app:profile-links-recheck {--limit=300}';

    protected $description = 'Check local profile links again when their last rel=me check is over a week old';

    public function handle(): int
    {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $stale = now()->subDays(ProfileFieldService::RECHECK_DAYS);

        $ids = ProfileField::query()
            ->whereNotNull('url')
            ->whereNotNull('checked_at')
            ->where('checked_at', '<', $stale)
            ->orderBy('checked_at')
            ->limit($limit * 4)
            ->pluck('profile_id')
            ->unique()
            ->values();

        $local = Profile::query()
            ->whereIn('id', $ids)
            ->whereNull('domain')
            ->whereNull('status')
            ->limit($limit)
            ->pluck('id');

        foreach ($local as $pid) {
            VerifyProfileLinks::dispatch((int) $pid, [], $stale->getTimestamp())->onQueue('low');
        }

        $this->info('Queued link checks for '.$local->count().' profiles');

        return self::SUCCESS;
    }
}
