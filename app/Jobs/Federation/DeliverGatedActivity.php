<?php

namespace App\Jobs\Federation;

use App\Exceptions\InvalidDeliveryDestinationException;
use App\Models\Profile;
use App\Services\ActivityPubDeliveryService;
use App\Services\Federation\GatedFederationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class DeliverGatedActivity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const RETRY_DELAYS = [30, 120, 600, 3600];

    private const RETRYABLE_STATUSES = [408, 425, 429];

    public $timeout = 60;

    public $tries = 5;

    public $maxExceptions = 1;

    public function __construct(
        protected int $fromProfileId,
        protected int $toProfileId,
        protected array $activity
    ) {}

    public function activity(): array
    {
        return $this->activity;
    }

    public function toProfileId(): int
    {
        return $this->toProfileId;
    }

    public function handle(): void
    {
        $from = Profile::find($this->fromProfileId);
        $to = Profile::find($this->toProfileId);

        if (! $from || ! $to || $from->domain !== null || $from->status !== null || $to->domain === null) {
            return;
        }

        if (! GatedFederationService::currentDelivery($this->activity, $from, $to)) {
            return;
        }

        $inbox = $to->inbox_url ?: $to->sharedInbox;

        if (! $inbox || ! app()->environment('production')) {
            return;
        }

        try {
            $response = ActivityPubDeliveryService::queue()
                ->from($from)
                ->to($inbox)
                ->payload($this->activity)
                ->deliver();
        } catch (InvalidDeliveryDestinationException|InvalidArgumentException) {
            return;
        }

        if ($response && ! self::shouldRetry($response->status())) {
            return;
        }

        $attempt = $this->attempts();

        if ($attempt > count(self::RETRY_DELAYS)) {
            Log::warning('DeliverGatedActivity: giving up', [
                'profile_id' => $from->id,
                'actor_id' => $to->id,
                'type' => $this->activity['type'] ?? null,
                'id' => $this->activity['id'] ?? null,
                'status' => $response?->status(),
            ]);

            return;
        }

        $this->release(self::RETRY_DELAYS[$attempt - 1]);
    }

    private static function shouldRetry(int $status): bool
    {
        return $status >= 500
            || ($status >= 300 && $status < 400)
            || in_array($status, self::RETRYABLE_STATUSES, true);
    }
}
