<?php

namespace App\Console\Commands\Internal;

use App\Console\Commands\Concerns\TriesEmails;
use App\Jobs\EmailPipeline\SendWeeklyDigest;
use App\Services\Email\EmailPreferenceService;
use App\Services\Email\WeeklyDigestService;
use Illuminate\Console\Command;

class SendWeeklyDigests extends Command
{
    use TriesEmails;

    protected $signature = 'email:weekly-digest
        {--try= : Send one now to this admin, even while the digest is off}';

    protected $description = 'Send the weekly digest to people who turned it on';

    public function handle(): int
    {
        if (filled($this->option('try'))) {
            return $this->tryWith(fn (int $userId) => SendWeeklyDigest::dispatchSync($userId, true));
        }

        if (! EmailPreferenceService::enabled(EmailPreferenceService::DIGEST)) {
            $this->info('The weekly digest is off.');

            return self::SUCCESS;
        }

        return $this->sendTo(WeeklyDigestService::claim(...), SendWeeklyDigest::dispatch(...));
    }
}
