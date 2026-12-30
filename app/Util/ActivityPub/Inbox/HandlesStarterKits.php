<?php

namespace App\Util\ActivityPub\Inbox;

use App\Models\Profile;
use App\Services\StarterKitService;
use App\Util\ActivityPub\Helpers;

trait HandlesStarterKits
{
    protected function handleStarterKitAnswer(bool $accepted): bool
    {
        $object = $this->payload['object'] ?? null;
        $requestId = is_array($object) ? ($object['id'] ?? null) : $object;

        if (! is_string($requestId) || ! str_starts_with($requestId, url('/kits/'))) {
            return false;
        }

        $actor = $this->starterKitActor();

        if ($actor) {
            StarterKitService::answer($actor, $requestId, $accepted, $this->payload['result'] ?? null);
        }

        return true;
    }

    protected function handleStarterKitStampDelete(): bool
    {
        $object = $this->payload['object'] ?? null;

        if (! StarterKitService::isKnownStamp($object)) {
            return false;
        }

        $actor = $this->starterKitActor();

        if ($actor) {
            StarterKitService::remoteStampDeleted($actor, $object);
        }

        return true;
    }

    protected function starterKitActor(): ?Profile
    {
        $url = $this->payload['actor'] ?? null;
        $url = is_array($url) ? ($url['id'] ?? null) : $url;

        if (! is_string($url) || ! Helpers::validateUrl($url)) {
            return null;
        }

        return Profile::query()->where('remote_url', $url)->whereNotNull('domain')->whereNull('status')->first();
    }
}
