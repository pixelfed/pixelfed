<?php

namespace App\Transformer\Api;

use App\Federation\Handlers\GroupContentHandler;
use App\Services\AccountService;
use App\Services\Groups\GroupMediaService;
use League\Fractal;

class GroupPostTransformer extends Fractal\TransformerAbstract
{
    public function transform($status): array
    {
        $metadata = GroupContentHandler::metadata($status);

        return [
            'id' => (string) $status->id,
            'gid' => $status->group_id ? (string) $status->group_id : null,
            'url' => '/groups/'.$status->group_id.'/p/'.$status->id,
            'title' => $status->title,
            'content' => $status->caption,
            'content_text' => $status->caption,
            'created_at' => str_replace('+00:00', 'Z', $status->created_at->format(DATE_RFC3339_EXTENDED)),
            'edited_at' => $status->edited_at ? str_replace('+00:00', 'Z', $status->edited_at->format(DATE_RFC3339_EXTENDED)) : null,
            'reblogs_count' => $status->reblogs_count ?? 0,
            'favourites_count' => $status->likes_count ?? 0,
            'reblogged' => null,
            'favourited' => null,
            'muted' => null,
            'sensitive' => (bool) $status->is_nsfw,
            'spoiler_text' => $status->cw_summary ?? '',
            'visibility' => $status->visibility,
            'application' => [
                'name' => 'web',
                'website' => null,
            ],
            'language' => $status->language,
            'pf_type' => $status->type,
            'reply_count' => (int) $status->reply_count ?? 0,
            'comments_disabled' => (bool) $status->comments_disabled,
            'pinned_at' => $status->pinned_at?->toAtomString(),
            'thread' => false,
            'media_attachments' => GroupMediaService::get($status->id),
            'replies' => [],
            'parent' => [],
            'place' => null,
            'local' => (bool) ! $status->remote_url,
            'remote_url' => $status->remote_url,
            'origin_url' => is_string($metadata['url'] ?? null) ? $metadata['url'] : $status->remote_url,
            'link' => is_array($metadata['link'] ?? null) ? $metadata['link'] : null,
            'account' => AccountService::get($status->profile_id, true),
            'poll' => [],
        ];
    }
}
