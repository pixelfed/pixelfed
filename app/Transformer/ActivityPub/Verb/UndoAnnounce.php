<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Status;
use League\Fractal;

class UndoAnnounce extends Fractal\TransformerAbstract
{
    public function transform(Status $status): array
    {
        $announce = (new Announce)->transform($status);
        $context = $announce['@context'];
        unset($announce['@context']);

        return [
            '@context' => $context,
            'id' => $status->permalink('/undo'),
            'actor' => $status->profile->permalink(),
            'type' => 'Undo',
            'object' => $announce,
        ];
    }
}
