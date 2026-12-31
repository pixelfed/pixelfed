<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Story;

class DeleteStory
{
    public function transform(Story $story): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $story->url().'#delete',
            'type' => 'Delete',
            'actor' => $story->profile->permalink(),
            'object' => [
                'id' => $story->url(),
                'type' => 'Story',
            ],
        ];
    }
}
