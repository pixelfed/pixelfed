<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Status;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedInteractionService;
use App\Services\GatedConversationService;
use League\Fractal;

class Announce extends Fractal\TransformerAbstract
{
    public function transform(Status $status): array
    {
        $parent = $status->parent();

        $gated = $parent && GatedConversationService::isGated($parent);

        if ($gated && (! GatedInteractionService::selfInteraction($parent, (int) $status->profile_id) || $parent->scope !== 'public')) {
            throw new \LogicException('Cannot share this gated object.');
        }

        return [
            '@context' => $gated ? GatedFederationService::STAMP_CONTEXT : GatedFederationService::AS_CONTEXT,
            ...($gated ? ['announceAuthorization' => GatedInteractionService::announceUrl($status)] : []),
            'id' => $status->permalink(),
            'type' => 'Announce',
            'actor' => $status->profile->permalink(),
            'to' => ['https://www.w3.org/ns/activitystreams#Public'],
            'cc' => [
                $status->profile->permalink(),
                $status->profile->follower_url ?? $status->profile->permalink('/followers'),
            ],
            'published' => $status->created_at->format(DATE_ISO8601),
            'object' => $parent ? ($parent->object_url ?: $parent->url()) : null,
        ];
    }
}
