<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Status;
use League\Fractal;

class DeleteNote extends Fractal\TransformerAbstract
{
    public function transform(Status $status): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $status->permalink('#delete'),
            'type' => 'Delete',
            'actor' => $status->profile->permalink(),
            'to' => ['https://www.w3.org/ns/activitystreams#Public'],
            'object' => [
                'id' => $status->url(),
                'type' => 'Tombstone',
            ],
        ];
    }
}
