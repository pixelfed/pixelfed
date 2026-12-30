<?php

namespace App\Console\Commands\Concerns;

use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use Closure;

trait TriesEmails
{
    /**
     * @param  Closure(int): mixed  $send
     */
    protected function tryWith(Closure $send): int
    {
        $user = User::query()->where('username', ltrim((string) $this->option('try'), '@'))->where('is_admin', true)->first();

        if (! $user) {
            $this->error('That is not an admin account.');

            return self::FAILURE;
        }

        if (! EmailPreferenceService::canReceive($user)) {
            $this->error('That account needs a confirmed email address first.');

            return self::FAILURE;
        }

        $send((int) $user->id);
        $this->info('Done. If there was something to say, it went to '.$user->email.'.');

        return self::SUCCESS;
    }

    /**
     * @param  Closure(int): list<int>  $claim
     * @param  Closure(int): mixed  $send
     */
    protected function sendTo(Closure $claim, Closure $send): int
    {
        $room = EmailPreferenceService::remainingToday();

        if ($room === 0) {
            $this->info('Today\'s email limit is used up.');

            return self::SUCCESS;
        }

        $ids = $claim($room);
        EmailPreferenceService::countSent(count($ids));

        foreach ($ids as $id) {
            $send($id);
        }

        $this->info('Queued '.count($ids).' emails.');

        return self::SUCCESS;
    }
}
