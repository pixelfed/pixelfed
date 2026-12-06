<?php

namespace App\Jobs\Federation;

use App\Models\Profile;
use App\Services\ActivityPubDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeliverMemberActivity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 120;

    public $tries = 2;

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<int, string>  $inboxes
     */
    public function __construct(
        protected int $profileId,
        protected int $groupId,
        protected array $activity,
        protected array $inboxes
    ) {}

    public function profileId(): int
    {
        return $this->profileId;
    }

    public function groupId(): int
    {
        return $this->groupId;
    }

    public function activity(): array
    {
        return $this->activity;
    }

    public function inboxes(): array
    {
        return $this->inboxes;
    }

    public function handle(): void
    {
        $profile = Profile::query()->whereNull('domain')->whereNull('status')->find($this->profileId);

        if (! $profile instanceof Profile || $this->inboxes === []) {
            return;
        }

        try {
            ActivityPubDeliveryService::pool($profile, $this->inboxes, $this->activity);
        } catch (Throwable $e) {
            Log::warning('DeliverMemberActivity: delivery aborted', [
                'group_id' => $this->groupId,
                'type' => $this->activity['type'] ?? null,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
