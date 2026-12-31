<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Like as LikeModel;

class Like
{
    public function transform(LikeModel $like): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $like->actor->permalink('#likes/'.$like->id),
            'type' => 'Like',
            'actor' => $like->actor->permalink(),
            'object' => $like->status->object_url ?: $like->status->url(),
        ];
    }
}
