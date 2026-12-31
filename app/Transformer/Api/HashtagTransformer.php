<?php

namespace App\Transformer\Api;

use App\Models\Hashtag;

class HashtagTransformer
{
    public function transform(Hashtag $hashtag): array
    {
        return [
            'name' => $hashtag->name,
            'url' => $hashtag->url(),
        ];
    }
}
