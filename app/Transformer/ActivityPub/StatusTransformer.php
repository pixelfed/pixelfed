<?php

namespace App\Transformer\ActivityPub;

use App\Models\Status;
use App\Services\ContentCredentials\ContentCredentialService;
use App\Services\Media\ExifData;
use App\Services\Media\FocalPoint;
use App\Services\MediaService;
use App\Services\PostLanguageService;
use App\Util\Lexer\Autolink;
use App\Util\Media\License;
use League\Fractal;

class StatusTransformer extends Fractal\TransformerAbstract
{
    public function transform(Status $status): array
    {
        $content = $status->caption ? nl2br(Autolink::create()->federated()->autolink($status->caption)) : '';

        $inReplyTo = $status->inReplyToUri();

        return [
            '@context' => [
                'https://www.w3.org/ns/activitystreams',
                'https://w3id.org/security/v1',
                [
                    'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
                    'featured' => [
                        'https://pixelfed.org/ns#featured' => ['@type' => '@id'],
                    ],
                    ...License::NOTE_CONTEXT_TERMS,
                    ...ContentCredentialService::NOTE_CONTEXT_TERMS,
                    ...ExifData::NOTE_CONTEXT_TERMS,
                    ...FocalPoint::NOTE_CONTEXT_TERMS,
                ],
            ],
            'id' => $status->url(),
            'type' => 'Note',
            'summary' => null,
            'content' => $content,
            ...PostLanguageService::contentMap($status->language, $content),
            'inReplyTo' => $inReplyTo,
            'published' => $status->created_at->toAtomString(),
            'url' => $status->url(),
            'attributedTo' => $status->profile->permalink(),
            'to' => [
                'https://www.w3.org/ns/activitystreams#Public',
            ],
            'cc' => [
                $status->profile->permalink('/followers'),
            ],
            'sensitive' => (bool) $status->is_nsfw,
            'attachment' => MediaService::activitypub($status->id, false, $status->profile_id),
            ...MediaService::noteLicense($status->id),
            'tag' => [],
            'location' => $status->place_id && $status->place ? array_filter([
                'type' => 'Place',
                'name' => $status->place->name,
                'longitude' => $status->place->approximate ? null : $status->place->long,
                'latitude' => $status->place->approximate ? null : $status->place->lat,
                'country' => $status->place->country,
            ], fn ($value) => $value !== null) : null,
        ];
    }
}
