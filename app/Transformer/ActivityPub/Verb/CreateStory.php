<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Story;

class CreateStory
{
    public function transform(Story $story): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $story->permalink(),
            'type' => 'Add',
            'actor' => $story->profile->permalink(),
            'to' => [
                $story->profile->permalink('/followers'),
            ],
            'object' => [
                'id' => $story->url(),
                'type' => 'Story',
                'object' => $story->bearcapUrl(),
            ],
        ];
    }
}
