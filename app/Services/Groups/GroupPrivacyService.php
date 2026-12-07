<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\ActivityPubFetchService;
use App\Services\GroupService;
use App\Services\NodeinfoService;
use Illuminate\Support\Facades\Cache;

class GroupPrivacyService
{
    const SOFTWARE_KEY = 'pf:groups:private:software:';

    const SOFTWARE_TTL = 86400;

    const MISS_TTL = 3600;

    const FOLLOWER_KEY = 'pf:groups:private:follower:';

    const FOLLOWER_TTL = 600;

    const DECLINED_KEY = 'pf:groups:private:declined:';

    const DECLINED_TTL = 86400;

    const NAMES = [
        'piefed' => 'PieFed',
    ];

    /**
     * @return array<string, string|null>
     */
    public static function rules(): array
    {
        $value = config_cache('groups.private.software');
        $entries = is_array($value) ? $value : explode(',', (string) $value);
        $rules = [];

        foreach ($entries as $entry) {
            $parts = explode(':', strtolower(trim((string) $entry)), 2);
            $name = trim($parts[0]);
            $version = trim($parts[1] ?? '');

            if (! preg_match('/^[a-z0-9_.-]{1,64}$/', $name)) {
                continue;
            }

            $rules[$name] = preg_match('/^\d+(\.\d+)*$/', $version) ? $version : null;
        }

        return $rules;
    }

    /**
     * @return list<array{name: string, version: string|null}>
     */
    public static function allowed(): array
    {
        $out = [];

        foreach (self::rules() as $name => $version) {
            $out[] = ['name' => self::NAMES[$name] ?? ucfirst($name), 'version' => $version];
        }

        return $out;
    }

    /**
     * @return array{name: string, version: string}|null
     */
    public static function software(?string $domain): ?array
    {
        $domain = strtolower(trim((string) $domain));

        if ($domain === '') {
            return null;
        }

        $cached = Cache::get(self::SOFTWARE_KEY.$domain);

        if (! is_array($cached)) {
            $info = NodeinfoService::get($domain);
            $software = is_array($info) && is_array($info['software'] ?? null) ? $info['software'] : [];
            $name = is_string($software['name'] ?? null) ? strtolower(trim(strip_tags($software['name']))) : '';
            $version = is_string($software['version'] ?? null) ? trim($software['version']) : '';
            $cached = ['name' => $name, 'version' => $version];

            Cache::put(self::SOFTWARE_KEY.$domain, $cached, $name !== '' ? self::SOFTWARE_TTL : self::MISS_TTL);
        }

        return is_string($cached['name'] ?? null) && $cached['name'] !== ''
            ? ['name' => $cached['name'], 'version' => (string) ($cached['version'] ?? '')]
            : null;
    }

    public static function cachedSoftware(string $domain): ?string
    {
        $cached = Cache::get(self::SOFTWARE_KEY.strtolower(trim($domain)));

        return is_array($cached) && is_string($cached['name'] ?? null) && $cached['name'] !== '' ? $cached['name'] : null;
    }

    public static function keepsPrivate(?string $domain): bool
    {
        $software = self::software($domain);

        if (! $software) {
            return false;
        }

        $rules = self::rules();

        if (! array_key_exists($software['name'], $rules)) {
            return false;
        }

        $minimum = $rules[$software['name']];

        return $minimum === null || self::atLeast($software['version'], $minimum);
    }

    public static function atLeast(string $version, string $minimum): bool
    {
        if (! preg_match('/^v?(\d+(?:\.\d+)*)/i', trim($version), $match)) {
            return false;
        }

        $have = explode('.', $match[1]);
        $need = explode('.', $minimum);
        $length = max(count($have), count($need));

        return version_compare(
            implode('.', array_pad($have, $length, '0')),
            implode('.', array_pad($need, $length, '0')),
            '>='
        );
    }

    public static function memberServer(Group $group, ?string $domain): bool
    {
        $domain = strtolower(trim((string) $domain));

        if ($domain === '' || GroupFederationService::blocksDomain($group, $domain)) {
            return false;
        }

        $member = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('join_request', false)
            ->where('local_profile', false)
            ->whereIn('profile_id', Profile::query()->select('id')->where('domain', $domain)->whereNull('status'))
            ->exists();

        return $member && self::keepsPrivate($domain);
    }

    /**
     * @return array<int, string>
     */
    public static function inboxes(Group $group): array
    {
        $ids = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('local_profile', false)
            ->where('join_request', false)
            ->pluck('profile_id');

        if ($ids->isEmpty()) {
            return [];
        }

        $profiles = Profile::query()->whereIn('id', $ids->all())
            ->whereNotNull('domain')
            ->whereNull('status')
            ->get(['id', 'domain', 'sharedInbox', 'inbox_url']);

        $allowed = $profiles->pluck('domain')
            ->map(fn ($domain) => strtolower((string) $domain))
            ->unique()
            ->filter(fn (string $domain) => ! GroupFederationService::blocksDomain($group, $domain) && self::keepsPrivate($domain))
            ->flip();

        return $profiles
            ->filter(fn (Profile $profile) => $allowed->has(strtolower((string) $profile->domain)))
            ->map(fn (Profile $profile) => $profile->sharedInbox ?: $profile->inbox_url)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function follows(Group $group, Profile $signer): bool
    {
        $domain = strtolower((string) $signer->domain);

        if ($domain === '' || ! is_string($signer->remote_url)) {
            return false;
        }

        if ($domain === strtolower((string) $group->domain)) {
            return true;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $followers = $metadata['followers'] ?? null;

        if (! is_string($followers) || ! str_starts_with(strtolower($followers), 'https://')) {
            return false;
        }

        $url = $followers.(str_contains($followers, '?') ? '&' : '?').'is_follower='.rawurlencode($signer->remote_url);

        return (bool) Cache::remember(
            self::FOLLOWER_KEY.hash('sha256', $group->id.'|'.$domain),
            self::FOLLOWER_TTL,
            fn () => ActivityPubFetchService::status($url) === 200
        );
    }

    public static function decline(Group $group, Profile $actor): void
    {
        if (! Cache::add(self::DECLINED_KEY.$group->id.':'.$actor->id, 1, self::DECLINED_TTL)) {
            return;
        }

        GroupService::log((string) $group->id, (string) $actor->id, 'group:join:declined', ['reason' => 'software']);
    }
}
