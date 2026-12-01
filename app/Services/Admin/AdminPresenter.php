<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Services\AccountService;
use App\Services\IpDataService;
use App\Services\StatusService;
use Illuminate\Support\Str;

class AdminPresenter
{
    public static function account(?int $profileId): ?array
    {
        if (! $profileId) {
            return null;
        }

        $account = AccountService::get($profileId, true);

        if (! $account) {
            return null;
        }

        return [
            'id' => (string) $account['id'],
            'acct' => $account['acct'],
            'username' => $account['username'] ?? $account['acct'],
            'display_name' => $account['display_name'] ?? '',
            'avatar' => $account['avatar'] ?? null,
            'url' => $account['url'] ?? null,
            'local' => (bool) ($account['local'] ?? false),
            'created_at' => $account['created_at'] ?? null,
            'followers_count' => (int) ($account['followers_count'] ?? 0),
            'statuses_count' => (int) ($account['statuses_count'] ?? 0),
            'note' => self::text($account['note_text'] ?? null, 200),
        ];
    }

    public static function network(?User $user): ?array
    {
        $data = IpDataService::forUser($user);

        if (! $data || (! $data['country'] && ! $data['asn'])) {
            return null;
        }

        return [
            'country' => $data['country']['name'] ?? null,
            'country_code' => $data['country']['code'] ?? null,
            'asn' => isset($data['asn']['number']) ? (int) $data['asn']['number'] : null,
            'asn_name' => $data['asn']['name'] ?? ($data['asn']['org'] ?? null),
        ];
    }

    public static function status(?int $statusId): ?array
    {
        if (! $statusId) {
            return null;
        }

        $status = StatusService::get($statusId, false);

        if (! $status) {
            return null;
        }

        $media = collect($status['media_attachments'] ?? [])
            ->map(fn ($item) => [
                'id' => (string) ($item['id'] ?? ''),
                'type' => $item['type'] ?? 'image',
                'url' => $item['url'] ?? null,
                'preview_url' => $item['preview_url'] ?? ($item['url'] ?? null),
                'description' => $item['description'] ?? null,
            ])
            ->values()
            ->all();

        return [
            'id' => (string) $status['id'],
            'url' => $status['url'] ?? null,
            'text' => self::text($status['content_text'] ?? strip_tags((string) ($status['content'] ?? '')), 2000),
            'spoiler_text' => $status['spoiler_text'] ?? '',
            'sensitive' => (bool) ($status['sensitive'] ?? false),
            'visibility' => $status['visibility'] ?? 'public',
            'in_reply_to_id' => $status['in_reply_to_id'] ?? null,
            'media' => $media,
            'created_at' => $status['created_at'] ?? null,
            'account_id' => isset($status['account']['id']) ? (string) $status['account']['id'] : null,
        ];
    }

    public static function text(?string $text, int $limit = 160): ?string
    {
        if ($text === null) {
            return null;
        }

        $clean = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)) ?? '');

        return $clean === '' ? null : Str::limit($clean, $limit, '…');
    }

    public static function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);
        $tld = str_contains($domain, '.') ? substr($domain, strrpos($domain, '.')) : '';

        return $local.'@••••'.$tld;
    }
}
