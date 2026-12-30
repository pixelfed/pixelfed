<?php

namespace App\Util\ActivityPub\Inbox;

use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\GatedInteractionService;
use App\Services\GatedConversationService;
use App\Services\NotificationService;
use App\Services\ReblogService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Log;

trait HandlesAnnouncements
{
    public function handleAnnounceActivity(): void
    {
        $actor = $this->validateAndFetchActor($this->payload['actor']);
        $activity = $this->payload['object'];

        if (! $actor || $actor->domain == null) {
            return;
        }

        try {
            $parent = Helpers::statusFetch($activity);
        } catch (\Exception $e) {
            $context = json_decode($e->getMessage(), true);

            Log::debug('Announce: skipped fetching status', [
                'actor' => $actor->id,
                'actor_domain' => $actor->domain,
                'reason' => is_array($context) ? $context : $e->getMessage(),
                'activity' => $activity,
            ]);

            return;
        }

        if (! $parent || $parent->local_only) {
            return;
        }

        $gated = GatedConversationService::isGated($parent);

        if ($gated && ! GatedInteractionService::acceptsShare($parent, $actor, $this->signingProfile(), $this->payload)) {
            return;
        }

        if (! $this->isShareableBy($parent, $actor)) {
            return;
        }

        if (RemoteVideoService::announcedByItsChannel($parent, $actor)) {
            return;
        }

        if ($this->isDomainBlocked($parent->profile_id, $actor->domain)) {
            return;
        }

        if ($this->isUserBlocked($parent->profile_id, $actor->id)) {
            return;
        }

        $status = Status::firstOrCreate([
            'profile_id' => $actor->id,
            'reblog_of_id' => $parent->id,
            'type' => 'share',
            'local' => false,
        ], [
            'caption' => '',
            'rendered' => '',
            ...($gated ? ['entities' => json_encode([
                'id' => $this->payload['id'],
                'announceAuthorization' => $this->payload['announceAuthorization'],
            ], JSON_THROW_ON_ERROR)] : []),
        ]);

        if (! $status->wasRecentlyCreated) {
            return;
        }

        NotificationService::firstOrCreateNotification($parent->profile_id, $actor->id, 'share', $parent->id, Status::class);

        $parent->reblogs_count = $parent->reblogs_count + 1;
        $parent->save();

        ReblogService::addPostReblog($parent->profile_id, $status->id);
    }

    protected function isShareableBy(Status $parent, Profile $actor): bool
    {
        if (in_array($parent->scope, ['public', 'unlisted'], true)) {
            return true;
        }

        return $parent->scope === 'private' && (string) $parent->profile_id === (string) $actor->id;
    }
}
