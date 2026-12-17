<?php

namespace App\Jobs\ProfilePipeline;

use App\Models\Profile;
use App\Services\ProfileLinks\ProfileLinkVerifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

class VerifyProfileLinks implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 180;

    public $uniqueFor = 300;

    public function __construct(public int $profileId, public array $targets = [], public ?int $staleBefore = null) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function handle(ProfileLinkVerifier $verifier): void
    {
        $profile = Profile::query()->whereNull('status')->find($this->profileId);

        if (! $profile) {
            return;
        }

        $verifier->verify(
            $profile,
            array_values(array_filter($this->targets, 'is_string')),
            $this->staleBefore ? Carbon::createFromTimestamp($this->staleBefore) : null,
        );
    }
}
