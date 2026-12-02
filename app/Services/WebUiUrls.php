<?php

namespace App\Services;

use App\Models\DmConversation;

class WebUiUrls
{
    /**
     * @param  array<string, mixed>|null  $account
     */
    public static function profile(?array $account): ?string
    {
        $acct = $account['acct'] ?? null;

        return is_string($acct) && $acct !== '' ? '/@'.$acct : null;
    }

    public static function profileById(int|string $id): ?string
    {
        if (! is_numeric($id)) {
            return null;
        }

        return self::profile(AccountService::get($id, true) ?: null);
    }

    public static function postById(int|string $id): ?string
    {
        if (! is_numeric($id)) {
            return null;
        }

        $status = StatusService::get($id, false);

        if (! is_array($status)) {
            return null;
        }

        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status = $status['reblog'];
        }

        $acct = $status['account']['acct'] ?? null;

        if (! is_string($acct) || $acct === '' || ! isset($status['id'])) {
            return null;
        }

        return '/p/'.$acct.'/'.$status['id'];
    }

    public static function tag(string $name): string
    {
        return '/tags/'.rawurlencode($name);
    }

    public static function messagesWith(int $viewerProfileId, int|string $profileId): string
    {
        if (! is_numeric($profileId) || (int) $profileId === $viewerProfileId) {
            return '/messages';
        }

        $conversation = DmConversation::query()->where('participants_hash', DmConversation::participantsHash([$viewerProfileId, (int) $profileId]))
            ->value('id');

        return $conversation ? '/messages/'.$conversation : '/messages';
    }
}
