<?php

namespace App\Services\Federation;

use App\Jobs\ProfilePipeline\RemoteProfileCountsPipeline;
use App\Models\Follower;
use App\Models\Profile;
use App\Services\AccountService;
use App\Services\FollowersSyncService;
use App\Services\InstanceService;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RemoteProfileCountsService
{
    public const QUEUE = 'low';

    public const COOLDOWN = 21600;

    public const MAX_TOTAL = 1000000000;

    private const COOLDOWN_KEY = 'pf:remote-profile-counts:v1:';

    private const COLLECTION_TYPES = ['Collection', 'OrderedCollection'];

    public static function followingUrlFromActor(array $actor): ?string
    {
        $following = $actor['following'] ?? null;

        if (is_array($following)) {
            $following = $following['id'] ?? null;
        }

        if (! is_string($following) || $following === '' || strlen($following) > 255) {
            return null;
        }

        $authority = FollowersSyncService::authority($following);

        return $authority && $authority === FollowersSyncService::authority($actor['id'] ?? null) ? $following : null;
    }

    public static function eligible(Profile $profile): bool
    {
        $host = ProfileBackfillService::host($profile);

        return ProfileBackfillService::enabled()
            && $profile->domain !== null
            && $profile->status === null
            && $host !== null
            && ! Helpers::isLocalDomain($host)
            && ! in_array($host, InstanceService::getBannedDomains(), true);
    }

    public static function queue(Profile $profile): bool
    {
        if (! self::eligible($profile) || ! Cache::add(self::COOLDOWN_KEY.$profile->id, 1, self::COOLDOWN)) {
            return false;
        }

        RemoteProfileCountsPipeline::dispatch((int) $profile->id)->onQueue(self::QUEUE);

        return true;
    }

    public static function sync(Profile $profile, ?Closure $fetcher = null): array
    {
        if (! self::eligible($profile)) {
            return [];
        }

        Cache::put(self::COOLDOWN_KEY.$profile->id, 1, self::COOLDOWN);

        $fetch = $fetcher ?? fn (string $url) => Helpers::fetchFromUrl($url);
        self::fillUrls($profile, $fetch);

        $result = [
            'followers' => self::total($profile, $profile->followers_url, $fetch, fn () => Follower::whereFollowingId($profile->id)->count()),
            'following' => self::total($profile, $profile->following_url, $fetch, fn () => Follower::whereProfileId($profile->id)->count()),
        ];

        if ($result['followers'] !== null) {
            $profile->followers_count = $result['followers'];
        }

        if ($result['following'] !== null) {
            $profile->following_count = $result['following'];
        }

        if ($profile->isDirty()) {
            $profile->save();
            Cache::forget('profile:follower_count:'.$profile->id);
            Cache::forget('profile:following_count:'.$profile->id);
            AccountService::del($profile->id);
        }

        return $result;
    }

    private static function fillUrls(Profile $profile, Closure $fetch): void
    {
        if ($profile->followers_url !== null && $profile->following_url !== null) {
            return;
        }

        $actor = self::get($fetch, (string) $profile->remote_url);

        if ($actor === null || ($actor['id'] ?? null) !== $profile->remote_url) {
            return;
        }

        $profile->followers_url ??= FollowersSyncService::followersUrlFromActor($actor);
        $profile->following_url ??= self::followingUrlFromActor($actor);
    }

    private static function total(Profile $profile, ?string $url, Closure $fetch, Closure $local): ?int
    {
        $host = ProfileBackfillService::host($profile);

        if (! is_string($url) || ! str_starts_with($url, 'https://') || strtolower((string) parse_url($url, PHP_URL_HOST)) !== $host) {
            return null;
        }

        $collection = self::get($fetch, $url);

        if ($collection === null) {
            return null;
        }

        $total = $collection['totalItems'] ?? null;
        $id = $collection['id'] ?? null;
        $valid = in_array($collection['type'] ?? null, self::COLLECTION_TYPES, true)
            && (! is_string($id) || strtolower((string) parse_url($id, PHP_URL_HOST)) === $host);

        if (! $valid) {
            return null;
        }

        if (! is_int($total) && ! (is_string($total) && ctype_digit($total))) {
            return (int) $local();
        }

        return min(self::MAX_TOTAL, max(0, (int) $total));
    }

    private static function get(Closure $fetch, string $url): ?array
    {
        if ($url === '') {
            return null;
        }

        try {
            $res = $fetch($url);
        } catch (Throwable) {
            return null;
        }

        return is_array($res) ? $res : null;
    }
}
