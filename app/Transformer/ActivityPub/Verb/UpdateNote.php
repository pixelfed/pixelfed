<?php

namespace App\Transformer\ActivityPub\Verb;

use App\Models\CustomEmoji;
use App\Models\Status;
use App\Services\ContentCredentials\ContentCredentialService;
use App\Services\Federation\ThreadCollectionService;
use App\Services\Groups\GroupMentionService;
use App\Services\Media\ExifData;
use App\Services\Media\FocalPoint;
use App\Services\MediaService;
use App\Services\PostLanguageService;
use App\Services\QuotePostService;
use App\Services\QuoteService;
use App\Services\ReplyApprovalService;
use App\Util\Lexer\Autolink;
use App\Util\Media\License;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use League\Fractal;

class UpdateNote extends Fractal\TransformerAbstract
{
    public function __construct(private readonly ?CarbonInterface $updatedAt = null) {}

    public function transform(Status $status): array
    {
        $mentions = $status->mentions->map(function ($mention) {
            $webfinger = $mention->emailUrl();
            $name = Str::startsWith($webfinger, '@') ?
                $webfinger :
                '@'.$webfinger;

            return [
                'type' => 'Mention',
                'href' => $mention->permalink(),
                'name' => $name,
            ];
        })->toArray();

        if ($status->in_reply_to_id != null) {
            $parent = $status->parent()?->profile;
            if ($parent) {
                $webfinger = $parent->emailUrl();
                $name = Str::startsWith($webfinger, '@') ?
                    $webfinger :
                    '@'.$webfinger;
                $reply = [
                    'type' => 'Mention',
                    'href' => $parent->permalink(),
                    'name' => $name,
                ];
                array_push($mentions, $reply);
            }
        }

        $hashtags = $status->hashtags->map(function ($hashtag) {
            return [
                'type' => 'Hashtag',
                'href' => $hashtag->url(),
                'name' => "#{$hashtag->name}",
            ];
        })->toArray();

        $emojis = CustomEmoji::scan(CustomEmoji::statusText($status), true) ?? [];
        $emoji = array_merge($emojis, $mentions);
        $tags = array_merge($emoji, $hashtags, GroupMentionService::tags($status));

        $content = $status->caption ? nl2br(Autolink::create()->federated()->autolink($status->caption)) : '';
        $content = QuotePostService::fallback($status, $content);
        $latestEdit = $this->updatedAt ? null : $status->edits()->latest()->first();
        $updated = $this->updatedAt ?? $latestEdit?->created_at ?? now();

        return [
            '@context' => [
                'https://w3id.org/security/v1',
                'https://www.w3.org/ns/activitystreams',
                [
                    'Hashtag' => 'as:Hashtag',
                    'sensitive' => 'as:sensitive',
                    'schema' => 'http://schema.org/',
                    'pixelfed' => 'http://pixelfed.org/ns#',
                    'commentsEnabled' => [
                        '@id' => 'pixelfed:commentsEnabled',
                        '@type' => 'schema:Boolean',
                    ],
                    'capabilities' => [
                        '@id' => 'pixelfed:capabilities',
                        '@container' => '@set',
                    ],
                    'announce' => [
                        '@id' => 'pixelfed:canAnnounce',
                        '@type' => '@id',
                    ],
                    'like' => [
                        '@id' => 'pixelfed:canLike',
                        '@type' => '@id',
                    ],
                    'reply' => [
                        '@id' => 'pixelfed:canReply',
                        '@type' => '@id',
                    ],
                    'toot' => 'http://joinmastodon.org/ns#',
                    'Emoji' => 'toot:Emoji',
                    ...QuoteService::NOTE_CONTEXT_TERMS,
                    ...QuotePostService::NOTE_CONTEXT_TERMS,
                    ...ReplyApprovalService::NOTE_CONTEXT_TERMS,
                    ...License::NOTE_CONTEXT_TERMS,
                    ...ContentCredentialService::NOTE_CONTEXT_TERMS,
                    ...ExifData::NOTE_CONTEXT_TERMS,
                    ...FocalPoint::NOTE_CONTEXT_TERMS,
                ],
            ],
            'id' => $status->permalink('#updates/'.($latestEdit->id ?? $updated->getTimestampMs())),
            'type' => 'Update',
            'actor' => $status->profile->permalink(),
            'published' => $updated->toAtomString(),
            'to' => $status->scopeToAudience('to'),
            'cc' => $status->scopeToAudience('cc'),
            'object' => [
                'id' => $status->url(),
                'type' => 'Note',
                'summary' => $status->is_nsfw ? $status->cw_summary : null,
                'content' => $content,
                ...PostLanguageService::contentMap($status->language, $content),
                'inReplyTo' => $status->inReplyToUri(),
                'published' => $status->created_at->toAtomString(),
                'url' => $status->url(),
                'attributedTo' => $status->profile->permalink(),
                'to' => $status->scopeToAudience('to'),
                'cc' => $status->scopeToAudience('cc'),
                'sensitive' => (bool) $status->is_nsfw,
                'attachment' => MediaService::activitypub($status->id, true, $status->profile_id),
                ...MediaService::noteLicense($status->id),
                'tag' => $tags,
                'commentsEnabled' => (bool) ! $status->comments_disabled,
                'interactionPolicy' => QuoteService::interactionPolicy($status),
                ...QuotePostService::noteFields($status),
                ...ReplyApprovalService::noteFields($status),
                ...ThreadCollectionService::noteFields($status),
                'updated' => $updated->toAtomString(),
                'capabilities' => [
                    'announce' => 'https://www.w3.org/ns/activitystreams#Public',
                    'like' => 'https://www.w3.org/ns/activitystreams#Public',
                    'reply' => $status->comments_disabled == true ? [] : 'https://www.w3.org/ns/activitystreams#Public',
                ],
                'location' => $status->place_id ? [
                    'type' => 'Place',
                    'name' => $status->place->name,
                    'longitude' => $status->place->long,
                    'latitude' => $status->place->lat,
                    'country' => $status->place->country,
                ] : null,
            ],
        ];
    }
}
