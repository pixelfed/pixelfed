<?php

namespace App\Services\Admin;

use App\Models\CustomEmoji;
use App\Models\Profile;
use App\Models\RegistrationBlock;
use App\Models\User;
use App\Services\AccountService;
use App\Services\IpDataService;
use App\Services\RegistrationBlockService;
use App\Services\StatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AdminPresenter
{
    public static function account(?int $profileId): ?array
    {
        if (! $profileId) {
            return null;
        }

        $account = AccountService::get($profileId, true) ?? self::fromProfile($profileId);

        if (! $account) {
            return null;
        }

        return [
            'id' => (string) $account['id'],
            'acct' => $account['acct'],
            'username' => $account['username'] ?? $account['acct'],
            'display_name' => $account['display_name'] ?? '',
            'emojis' => $account['emojis'] ?? [],
            'avatar' => $account['avatar'] ?? null,
            'url' => $account['url'] ?? null,
            'local' => (bool) ($account['local'] ?? false),
            'created_at' => $account['created_at'] ?? null,
            'followers_count' => (int) ($account['followers_count'] ?? 0),
            'statuses_count' => (int) ($account['statuses_count'] ?? 0),
            'note' => self::text($account['note_text'] ?? null, 200),
        ];
    }

    protected static function fromProfile(int $profileId): ?array
    {
        $profile = Profile::find($profileId);

        if (! $profile || $profile->status === 'delete') {
            return null;
        }

        $local = $profile->domain === null;

        return [
            'id' => (string) $profile->id,
            'acct' => $local ? $profile->username : ltrim((string) $profile->username, '@'),
            'username' => $profile->username,
            'display_name' => $profile->name ?? '',
            'avatar' => $profile->avatarUrl(),
            'url' => $profile->url(),
            'local' => $local,
            'created_at' => $profile->created_at?->toJSON(),
            'followers_count' => (int) $profile->followers_count,
            'statuses_count' => (int) $profile->status_count,
            'note_text' => $profile->bio ? strip_tags($profile->bio) : null,
            'emojis' => CustomEmoji::forProfile($profile),
        ];
    }

    public static function network(?User $user): ?array
    {
        return self::compactNetwork(IpDataService::forUser($user));
    }

    public static function networks(iterable $users): array
    {
        $users = collect($users);
        $ips = $users->pluck('app_register_ip')->filter()->unique()->values()->all();
        $lookups = $ips && IpDataService::available() ? IpDataService::lookupMany($ips) : [];
        $out = [];

        foreach ($users as $user) {
            $data = ($user->app_register_ip ? ($lookups[$user->app_register_ip] ?? null) : null)
                ?? IpDataService::fromStamp($user->signup_country, $user->signup_asn !== null ? (int) $user->signup_asn : null);
            $out[$user->id] = self::compactNetwork($data);
        }

        return $out;
    }

    public static function compactNetwork(?array $data): ?array
    {
        if (! $data || (empty($data['country']) && empty($data['asn']))) {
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
            'emojis' => $status['emojis'] ?? [],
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

    public static function email(?string $email, User $actor): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        return $actor->is_admin ? $email : self::maskEmail($email);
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

    public static function signupRules(array $rules): array
    {
        if (! $rules) {
            return [];
        }

        $collection = collect($rules);
        $labels = [
            'asn' => IpDataService::asnLabels($collection->where('type', 'asn')->pluck('pattern')->all()),
            'country' => IpDataService::countryLabels($collection->where('type', 'country')->pluck('pattern')->all()),
        ];
        $week = self::ruleWeekHits($collection->pluck('id')->all());
        $creators = User::query()->whereIn('id', $collection->pluck('created_by')->filter()->unique())->pluck('username', 'id');

        return $collection->map(fn (RegistrationBlock $rule) => [
            'id' => (string) $rule->id,
            'type' => $rule->type,
            'match_type' => $rule->match_type,
            'pattern' => $rule->pattern,
            'label' => match ($rule->type) {
                'asn' => $labels['asn'][(int) $rule->pattern] ?? null,
                'country' => $labels['country'][strtoupper($rule->pattern)] ?? null,
                default => null,
            },
            'note' => $rule->note,
            'status' => $rule->status(),
            'is_active' => (bool) $rule->is_active,
            'block_logins' => (bool) $rule->block_logins,
            'can_block_logins' => in_array($rule->type, RegistrationBlockService::LOGIN_TYPES, true),
            'expires_at' => $rule->expires_at?->toJSON(),
            'hits' => (int) $rule->hits,
            'hits_week' => (int) ($week[$rule->id] ?? 0),
            'last_hit_at' => $rule->last_hit_at?->toJSON(),
            'created_by' => $rule->created_by ? ($creators[$rule->created_by] ?? null) : null,
            'created_at' => $rule->created_at?->toJSON(),
        ])->values()->all();
    }

    public static function ruleWeekHits(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        try {
            return DB::table('registration_block_daily')
                ->whereIn('registration_block_id', $ids)
                ->where('day', '>=', now()->subDays(6)->toDateString())
                ->where('is_login', false)
                ->selectRaw('registration_block_id, sum(hits) as total')
                ->groupBy('registration_block_id')
                ->pluck('total', 'registration_block_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
