<?php

namespace App\Console\Commands\Internal;

use App\Console\Commands\Concerns\TriesEmails;
use App\Jobs\EmailPipeline\SendInactiveAccount;
use App\Services\Email\EmailPreferenceService;
use App\Services\Email\InactiveAccountService;
use Illuminate\Console\Command;

class SendInactiveAccounts extends Command
{
    use TriesEmails;

    protected $signature = 'email:inactive
        {--try= : Send one now to this admin, even while these emails are off}';

    protected $description = 'Email people who have not opened Pixelfed for six months';

    public function handle(): int
    {
        if (filled($this->option('try'))) {
            return $this->tryWith(fn (int $userId) => SendInactiveAccount::dispatchSync($userId, true));
        }

        if (! EmailPreferenceService::enabled(EmailPreferenceService::INACTIVE)) {
            $this->info('Emails to inactive accounts are off.');

            return self::SUCCESS;
        }

        return $this->sendTo(InactiveAccountService::claim(...), SendInactiveAccount::dispatch(...));
    }
}
