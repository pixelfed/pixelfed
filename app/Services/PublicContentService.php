<?php

namespace App\Services;

use App\Models\AccountInterstitial;
use App\Models\Hashtag;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Services\Federation\FederationPolicy;
use Illuminate\Support\Facades\Cache;

class PublicContentService
{
    public const MEDIA_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album', RemoteVideo::STATUS_TYPE];

    public static function restricted(): bool
    {
        return (bool) config_cache('instance.restricted.enabled');
    }

    public static function tagsArePublic(): bool
    {
        return (bool) config('instance.discover.tags.is_public');
    }

    public static function localProfile(string $username): ?Profile
    {
        if ($username === '' || strlen($username) > 120) {
            return null;
        }

        return Profile::query()
            ->whereNull('domain')
            ->where('username', $username)
            ->first();
    }

    public static function unavailable(Profile $profile, bool $guest): bool
    {
        if ($profile->status !== null) {
            return true;
        }

        return $guest && self::flaggedAsSpam($profile);
    }

    public static function flaggedAsSpam(Profile $profile): bool
    {
        if (! $profile->user_id) {
            return false;
        }

        return (bool) Cache::remember('profile:ai-check:spam-login:'.$profile->id, 3600, function () use ($profile) {
            return AccountInterstitial::query()
                ->where('user_id', $profile->user_id)
                ->where('is_spam', 1)
                ->exists();
        });
    }

    public static function bannedUrl(mixed $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        $host = FederationPolicy::host($url);

        return $host !== '' && ! FederationPolicy::allows($host);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function account(int|string $id, bool $hideSensitive = true): ?array
    {
        if (! is_numeric($id) || ($hideSensitive && SensitiveProfileService::has($id))) {
            return null;
        }

        $account = AccountService::get($id, true);

        if (! is_array($account) || ! isset($account['id']) || self::bannedUrl($account['url'] ?? null)) {
            return null;
        }

        return self::profileIsVisible((int) $id) ? $account : null;
    }

    public static function profileIsVisible(int $id): bool
    {
        return (bool) Cache::remember('pf:public:profile-visible:'.$id, 300, function () use ($id) {
            $profile = Profile::query()->find($id);

            return $profile !== null && ! self::unavailable($profile, true);
        });
    }

    /**
     * @param  array<string, mixed>|null  $account
     */
    public static function accountIsOpen(?array $account): bool
    {
        return is_array($account) && ! ($account['locked'] ?? false) && data_get($account, 'moved.id') === null;
    }

    /**
     * @param  array<string, mixed>|null  $account
     */
    public static function accountIsRemoteLocked(?array $account): bool
    {
        return is_array($account)
            && ($account['local'] ?? null) === false
            && ($account['locked'] ?? false)
            && data_get($account, 'moved.id') === null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function status(int|string $id, bool $hideSensitive = true): ?array
    {
        if (! is_numeric($id)) {
            return null;
        }

        $status = StatusService::get($id, false);

        if (! is_array($status) || ! self::statusIsPublic($status, $hideSensitive)) {
            return null;
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public static function statusIsPublic(array $status, bool $hideSensitive = true): bool
    {
        if (! isset($status['id'], $status['account']['id'])) {
            return false;
        }

        if (! in_array($status['visibility'] ?? null, ['public', 'unlisted'], true) || isset($status['reblog'])) {
            return false;
        }

        if (($status['pf_type'] ?? null) === 'archived' || self::bannedUrl($status['url'] ?? null) || LocalOnlyService::status($status)) {
            return false;
        }

        $account = self::account($status['account']['id'], $hideSensitive);

        return self::accountIsOpen($account)
            || (! empty($status['in_reply_to_id']) && self::accountIsRemoteLocked($account));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function share(int|string $id): ?array
    {
        $status = StatusService::get($id, false);

        if (! is_array($status) || ! in_array($status['visibility'] ?? null, ['public', 'unlisted'], true)) {
            return null;
        }

        $reblog = $status['reblog'] ?? null;

        if (! is_array($reblog) || ! self::statusIsPublic($reblog)) {
            return null;
        }

        return $status;
    }

    public static function hashtag(string $name): ?Hashtag
    {
        $name = ltrim(trim($name), '#');

        if ($name === '' || mb_strlen($name) > 124) {
            return null;
        }

        $query = Hashtag::query();

        if (db_is_pgsql()) {
            $escaped = addcslashes($name, '%_\\');
            $query->where(fn ($q) => $q->where('name', 'ilike', $escaped)->orWhere('slug', 'ilike', $escaped));
        } else {
            $query->where(fn ($q) => $q->where('name', $name)->orWhere('slug', $name));
        }

        $tag = $query->first();

        return $tag && ! $tag->is_banned ? $tag : null;
    }
}
