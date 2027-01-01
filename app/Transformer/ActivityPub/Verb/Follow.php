<?php

namespace App\Transformer\ActivityPub\Verb;

class Follow
{
    public function transform($follower): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'type' => 'Follow',
            'actor' => $follower->actor->permalink(),
            'object' => $follower->target->permalink(),
        ];
    }
}
