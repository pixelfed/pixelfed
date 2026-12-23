<?php

namespace App\Federation\ActivityBuilders;

use App\Models\Profile;

class RejectFollowActivityBuilder
{
    public function build(Profile $target, Profile $follower, int $followId): array
    {
        $actorId = $target->permalink();

        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $actorId.'#rejects/follows/'.$followId,
            'type' => 'Reject',
            'actor' => $actorId,
            'object' => [
                'id' => $follower->remote_url.'#follows/'.$followId,
                'type' => 'Follow',
                'actor' => $follower->remote_url,
                'object' => $actorId,
            ],
        ];
    }
}
