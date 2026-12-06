<?php

namespace App\Jobs\Federation;

use App\Models\Group;
use App\Services\ActivityPubDeliveryService;
use App\Services\Groups\GroupFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeliverGroupActivity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 280;

    public $tries = 2;

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<int, string>  $inboxes
     */
    public function __construct(
        protected int $groupId,
        protected array $activity,
        protected array $inboxes
    ) {}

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
        if ($this->inboxes === []) {
            return;
        }

        $group = Group::query()->find($this->groupId);

        if (! $group || ! GroupFederationService::federates($group)) {
            return;
        }

        try {
            ActivityPubDeliveryService::pool(GroupFederationService::ensureKeys($group), $this->inboxes, $this->activity);
        } catch (Throwable $e) {
            Log::warning('DeliverGroupActivity: delivery aborted', [
                'group_id' => $this->groupId,
                'type' => $this->activity['type'] ?? null,
                'inboxes' => count($this->inboxes),
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
