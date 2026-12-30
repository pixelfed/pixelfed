<?php

namespace App\Console\Commands\Internal;

use App\Services\CuratedOnboardingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('onboarding:close-expired')]
#[Description('Close onboarding applications whose email confirmation link expired')]
class OnboardingCloseExpired extends Command
{
    public function handle(): int
    {
        $closed = CuratedOnboardingService::closeExpired();

        $this->info('Closed '.$closed.' '.($closed === 1 ? 'application' : 'applications').'.');

        return self::SUCCESS;
    }
}
