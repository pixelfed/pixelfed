<?php

namespace App\Jobs\EmailPipeline;

use App\Mail\WeeklyDigest;
use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use App\Services\Email\InactiveAccountService;
use App\Services\Email\WeeklyDigestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

class SendWeeklyDigest implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function __construct(public int $userId, public bool $trial = false)
    {
        $this->onQueue('low');
    }

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    public function handle(): void
    {
        $user = User::query()->find($this->userId);

        if (! $user || ! EmailPreferenceService::canReceive($user) || (! $this->trial && ! $this->due($user))) {
            return;
        }

        $digest = WeeklyDigestService::build($user);

        if (! $digest) {
            return;
        }

        Mail::mailer(config('instance.emails.mailer') ?: null)->to($user->email)->send(new WeeklyDigest($user, $digest));
    }

    protected function due(User $user): bool
    {
        return EmailPreferenceService::enabled(EmailPreferenceService::DIGEST)
            && EmailPreferenceService::wants((int) $user->id, EmailPreferenceService::DIGEST)
            && ! InactiveAccountService::away($user);
    }
}
