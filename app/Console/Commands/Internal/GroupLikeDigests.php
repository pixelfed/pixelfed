<?php

namespace App\Console\Commands\Internal;

use App\Models\GroupLikeDigest;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class GroupLikeDigests extends Command
{
    protected $signature = 'app:group-like-digests';

    protected $description = 'Send the once a day summary of likes on group posts to people who chose it';

    public function handle(): int
    {
        $sent = 0;

        GroupLikeDigest::query()
            ->where('sent_at', '<=', now()->subDay())
            ->chunkById(200, function (Collection $digests) use (&$sent) {
                foreach ($digests as $digest) {
                    if (GroupNotificationService::sendDigest($digest)) {
                        $sent++;
                    }
                }
            }, 'profile_id');

        $this->info("Sent {$sent} like summaries.");

        return self::SUCCESS;
    }
}
