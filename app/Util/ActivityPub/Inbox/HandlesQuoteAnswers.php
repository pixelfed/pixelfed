<?php

namespace App\Util\ActivityPub\Inbox;

use App\Models\Profile;
use App\Services\QuotePostService;
use App\Util\ActivityPub\Helpers;

trait HandlesQuoteAnswers
{
    protected function handleQuoteAnswer(bool $accepted): bool
    {
        $object = $this->payload['object'] ?? null;

        if (! QuotePostService::isKnownRequest($object)) {
            return false;
        }

        $actor = $this->quoteAnswerActor();

        if ($actor) {
            QuotePostService::answered($actor, $object, $accepted, $this->payload['result'] ?? null);
        }

        return true;
    }

    protected function handleQuoteStampDelete(): bool
    {
        $object = $this->payload['object'] ?? null;

        if (! QuotePostService::isKnownStamp($object)) {
            return false;
        }

        $actor = $this->quoteAnswerActor();

        if ($actor) {
            QuotePostService::stampDeleted($actor, $object);
        }

        return true;
    }

    protected function quoteAnswerActor(): ?Profile
    {
        $url = $this->payload['actor'] ?? null;
        $url = is_array($url) ? ($url['id'] ?? null) : $url;

        if (! is_string($url) || ! Helpers::validateUrl($url)) {
            return null;
        }

        $actor = Profile::query()->where('remote_url', $url)->whereNotNull('domain')->whereNull('status')->first();
        $signer = $this->signingProfile();

        if ($actor && $signer && (int) $signer->id !== (int) $actor->id) {
            return null;
        }

        return $actor;
    }
}
