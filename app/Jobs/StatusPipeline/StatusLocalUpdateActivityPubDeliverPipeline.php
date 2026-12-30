<?php

namespace App\Jobs\StatusPipeline;

use App\Models\Status;
use App\Services\ActivityPubFanoutService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\StatusFederationGate;
use App\Services\FractalService;
use App\Services\GatedConversationService;
use App\Services\Media\AltTextService;
use App\Services\Status\StatusAudienceService;
use App\Transformer\ActivityPub\Verb\UpdateNote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class StatusLocalUpdateActivityPubDeliverPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $status;

    protected bool $altText = false;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Status $status, bool $altText = false)
    {
        $this->status = $status;
        $this->altText = $altText;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $status = $this->status;

        if (! $status) {
            Log::info('StatusLocalUpdateActivityPubDeliverPipeline: Status no longer exists, skipping job');

            return;
        }

        if ($this->altText) {
            AltTextService::sent((int) $status->id);
        }

        $profile = $status->profile;

        if (! $profile) {
            Log::info("StatusLocalUpdateActivityPubDeliverPipeline: Profile no longer exists for status {$status->id}, skipping job");

            return;
        }

        if ($status->local == false || $status->url || $status->uri || $status->local_only) {
            return;
        }

        if (GatedConversationService::isGated($status)) {
            GatedFederationService::deliverUpdate($status);

            return;
        }

        if (StatusFederationGate::waiting($status->id)) {
            return;
        }

        $audience = StatusAudienceService::inboxes($status, $profile);

        if (empty($audience) || ! in_array($status->scope, ['public', 'unlisted', 'private'])) {
            return;
        }

        switch ($status->type) {
            case 'poll':
                return;

            default:
                $activitypubObject = new UpdateNote($this->altText ? now() : null);
                break;
        }

        $activity = FractalService::item($status, $activitypubObject);

        ActivityPubFanoutService::dispatch($profile, $activity, $audience, $status->scope === 'private');
    }
}
