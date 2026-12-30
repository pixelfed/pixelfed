<?php

namespace App\Services\Status;

use App\Models\Like;
use App\Models\Profile;
use App\Models\QuotePost;
use App\Models\Status;
use App\Services\FollowerService;
use App\Services\ReplyApprovalService;
use Illuminate\Database\Eloquent\Builder;

class StatusDeleteAudienceService
{
    public const SCOPES = ['public', 'unlisted', 'private'];

    public static function inboxes(Status $status, ?Profile $profile = null): array
    {
        $profile ??= $status->profile;

        if (! $profile) {
            return [];
        }

        $inboxes = StatusAudienceService::inboxes($status, $profile);

        if (! in_array($status->scope, self::SCOPES, true) || ReplyApprovalService::isPending($status->id)) {
            return $inboxes;
        }

        $reached = [
            ...self::remoteInboxes(Like::query()->where('status_id', $status->id)->select('profile_id')),
            ...self::remoteInboxes(self::related($status)->select('profile_id')),
            ...self::remoteInboxes(QuotePost::query()->where('quoted_status_id', $status->id)->select('profile_id')),
            ...self::sharerAudience($status),
            ...StatusFetcherService::inboxes($status->id),
        ];

        return self::clean([...$inboxes, ...$reached]);
    }

    private static function related(Status $status): Builder
    {
        return Status::query()->where(function (Builder $query) use ($status) {
            $query->where('in_reply_to_id', $status->id)
                ->orWhere(fn (Builder $inner) => $inner->where('reblog_of_id', $status->id)->where('type', 'share'));
        });
    }

    private static function remoteInboxes(Builder $profileIds): array
    {
        return Profile::query()
            ->whereIn('id', $profileIds)
            ->whereNotNull('domain')
            ->whereNull('status')
            ->get(['sharedInbox', 'inbox_url'])
            ->map(fn (Profile $profile) => $profile->sharedInbox ?: $profile->inbox_url)
            ->all();
    }

    private static function sharerAudience(Status $status): array
    {
        $sharers = Profile::query()
            ->whereIn('id', Status::query()->where('reblog_of_id', $status->id)->where('type', 'share')->select('profile_id'))
            ->whereNull('domain')
            ->whereNull('status')
            ->pluck('id');

        $inboxes = [];

        foreach ($sharers as $sharer) {
            foreach (FollowerService::audience($sharer) as $inbox) {
                $inboxes[] = $inbox;
            }
        }

        return $inboxes;
    }

    private static function clean(array $inboxes): array
    {
        return array_values(array_unique(array_filter(
            $inboxes,
            fn ($inbox) => is_string($inbox) && trim($inbox) !== ''
        )));
    }
}
