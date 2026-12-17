<?php

namespace App\Util\ActivityPub\Inbox;

use App\Services\CollectionInboxService;
use App\Services\PostCollectionService;

trait HandlesCollections
{
    public function handleCollectionAdd(): void
    {
        if (PostCollectionService::enabled()) {
            CollectionInboxService::add($this->payload);
        }
    }

    public function handleRemoveActivity(): void
    {
        if (! $this->payloadHasKeys(['actor', 'object', 'target']) || ! PostCollectionService::enabled()) {
            return;
        }

        CollectionInboxService::remove($this->payload);
    }

    public function handleCollectionUpsert(): void
    {
        if (PostCollectionService::enabled()) {
            CollectionInboxService::upsert($this->payload);
        }
    }
}
