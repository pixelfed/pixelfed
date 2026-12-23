<?php

namespace App\Services\Status;

use App\Models\Profile;
use App\Models\Status;
use App\Services\Groups\GroupMentionService;
use App\Services\ReplyApprovalService;

class StatusAudienceService
{
    /**
     * Followers' inboxes, plus mentioned remote accounts and groups and the
     * remote author being replied to.
     *
     * @return array<int, string>
     */
    public static function inboxes(Status $status, ?Profile $profile = null): array
    {
        $profile ??= $status->profile;

        if (! $profile) {
            return [];
        }

        $parentInbox = [];

        if ($status->in_reply_to_profile_id) {
            $parent = Profile::find($status->in_reply_to_profile_id);

            if ($parent && $parent->domain !== null) {
                $parentInbox = [$parent->sharedInbox ?? $parent->inbox_url];
            }
        }

        if (in_array($status->type, ['story:reply', 'story:reaction'], true)) {
            return self::clean($parentInbox);
        }

        if (ReplyApprovalService::isPending($status->id)) {
            return self::clean(ReplyApprovalService::approverInboxes($status) ?: $parentInbox);
        }

        $audience = $profile->getAudienceInbox();

        $mentions = $status->mentions
            ->filter(fn ($m) => $m->domain !== null)
            ->map(fn ($m) => $m->sharedInbox ?? $m->inbox_url)
            ->values()
            ->toArray();

        return self::clean(array_merge($audience, $mentions, $parentInbox, self::videoInbox($status), GroupMentionService::inboxes($status)));
    }

    protected static function videoInbox(Status $status): array
    {
        if (! $status->in_reply_to_id || ! in_array($status->scope, ['public', 'unlisted'], true)) {
            return [];
        }

        $video = ReplyApprovalService::videoRoot((int) $status->in_reply_to_id);
        $owner = $video ? Profile::query()->whereNotNull('domain')->find($video->profile_id) : null;

        return $owner ? [$owner->sharedInbox ?? $owner->inbox_url] : [];
    }

    /**
     * @param  array<int, mixed>  $inboxes
     * @return array<int, string>
     */
    protected static function clean(array $inboxes): array
    {
        return array_values(array_unique(array_filter(
            $inboxes,
            fn ($inbox) => is_string($inbox) && trim($inbox) !== ''
        )));
    }
}
