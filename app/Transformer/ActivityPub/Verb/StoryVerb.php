<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\Story;
use App\Services\StoryOverlayService;
use App\Services\StoryPollService;
use App\Services\StoryService;
use Illuminate\Support\Facades\Storage;
use League\Fractal;

class StoryVerb extends Fractal\TransformerAbstract
{
    public function transform(Story $story): array
    {
        $type = $story->type == 'photo' ? 'Image' :
            ($story->type == 'video' ? 'Video' :
            'Document');

        $post = is_array($story->story) && is_array($story->story['post'] ?? null) ? $story->story['post'] : null;
        $overlays = StoryOverlayService::forFederation($story);

        return array_filter([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $story->url(),
            'type' => 'Story',
            'to' => [
                $story->profile->permalink('/followers'),
            ],
            'cc' => [],
            'attributedTo' => $story->profile->permalink(),
            'published' => $story->created_at->toAtomString(),
            'expiresAt' => $story->expires_at->toAtomString(),
            'duration' => $story->duration,
            'can_reply' => (bool) $story->can_reply && StoryService::repliesEnabled(),
            'can_react' => (bool) $story->can_react,
            'attachment' => [
                'type' => $type,
                'url' => url(Storage::url($story->path)),
                'mediaType' => $story->mime,
            ],
            'overlays' => $overlays ?: null,
            'poll' => StoryPollService::forFederation($story),
            'tag' => $post && is_string($post['uri'] ?? null) ? [[
                'type' => 'Link',
                'mediaType' => 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"',
                'href' => $post['uri'],
                'name' => is_string($post['url'] ?? null) ? $post['url'] : $post['uri'],
            ]] : null,
        ], fn ($value) => $value !== null);
    }
}
