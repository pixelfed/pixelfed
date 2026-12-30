<?php

namespace App\Util\ActivityPub\Inbox;

use App\Services\ReplyApprovalService;
use App\Util\ActivityPub\Helpers;

trait HandlesReplyApprovals
{
    public function handleApproveReplyActivity(): void
    {
        $actorUrl = Helpers::pluckval($this->payload['actor'] ?? null);

        if (! is_string($actorUrl)) {
            return;
        }

        $actor = $this->validateAndFetchActor($actorUrl);

        if (! $actor || $actor->domain === null) {
            return;
        }

        $signer = $this->signingProfile();

        if ($signer && (string) $signer->id !== (string) $actor->id) {
            return;
        }

        ReplyApprovalService::approve($this->payload, $actor);
    }
}
