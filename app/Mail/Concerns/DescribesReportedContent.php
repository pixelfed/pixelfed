<?php

namespace App\Mail\Concerns;

use App\Services\AccountService;
use App\Services\StatusService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

trait DescribesReportedContent
{
    /**
     * @return array{acct: string, joined: string, posts: string, followers: string}|null
     */
    protected function describeAccount(int|string|null $profileId): ?array
    {
        $account = $profileId ? AccountService::get($profileId, true) : null;

        if (! is_array($account) || ! isset($account['acct'])) {
            return null;
        }

        return [
            'acct' => (string) $account['acct'],
            'joined' => Carbon::parse($account['created_at'])->diffForHumans(),
            'posts' => number_format((int) ($account['statuses_count'] ?? 0)),
            'followers' => number_format((int) ($account['followers_count'] ?? 0)),
        ];
    }

    /**
     * @return array{acct: string, profile_id: string, text: string, posted: string, media: int}|null
     */
    protected function describePost(int|string|null $statusId): ?array
    {
        $status = $statusId ? StatusService::get($statusId, false) : null;

        if (! is_array($status) || ! isset($status['account']['acct'])) {
            return null;
        }

        return [
            'acct' => (string) $status['account']['acct'],
            'profile_id' => (string) $status['account']['id'],
            'text' => Str::limit(Str::squish(strip_tags((string) ($status['content'] ?? ''))), 300),
            'posted' => Carbon::parse($status['created_at'])->diffForHumans(),
            'media' => count($status['media_attachments'] ?? []),
        ];
    }
}
