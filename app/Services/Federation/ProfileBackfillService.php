<?php

namespace App\Services\Federation;

use App\Jobs\ProfilePipeline\ProfileBackfillPipeline;
use App\Models\Profile;
use App\Services\InstanceService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ProfileBackfillService
{
    public const CHECKING = 'checking';

    public const DONE = 'done';

    public const QUEUE = 'low';

    private const STATE_KEY = 'pf:backfill:profiles:v1:';

    private const QUOTA_KEY = 'pf:backfill:profiles:person:';

    private const HOST_KEY = 'pf:backfill:profiles:host:';

    private const CHECKING_TTL = 600;

    private const DONE_TTL = 86400;

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled')
            && (bool) config_cache('federation.activitypub.profile_backfill.enabled');
    }

    public static function host(Profile $profile): ?string
    {
        $url = $profile->remote_url;
        $host = is_string($url) && str_starts_with($url, 'https://') ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    public static function outboxUrl(Profile $profile): ?string
    {
        $url = $profile->outbox_url;
        $host = self::host($profile);

        if (! is_string($url) || $host === null || ! str_starts_with($url, 'https://') || strlen($url) > 2048) {
            return null;
        }

        return strtolower((string) parse_url($url, PHP_URL_HOST)) === $host ? $url : null;
    }

    public static function eligible(Profile $profile): bool
    {
        $host = self::host($profile);

        return $profile->domain !== null
            && $profile->status === null
            && $host !== null
            && self::outboxUrl($profile) !== null
            && ! Helpers::isLocalDomain($host)
            && ! in_array($host, InstanceService::getBannedDomains(), true)
            && ! in_array(strtolower((string) $profile->domain), InstanceService::getBannedDomains(), true)
            && ! RemoteVideoChannelService::isChannel($profile->id);
    }

    public static function queue(Profile $profile, ?int $viewerId = null): ?array
    {
        if (! self::enabled() || ! self::eligible($profile)) {
            return null;
        }

        $state = self::state((int) $profile->id);

        if ($state !== null && ! self::due($state)) {
            return self::present($profile, $state);
        }

        if ($viewerId !== null && ! self::allowed($viewerId)) {
            return $state === null ? null : self::present($profile, $state);
        }

        if (! self::hostAllowed((string) self::host($profile))) {
            return $state === null ? null : self::present($profile, $state);
        }

        $state = ['state' => self::CHECKING, 'checked_at' => $state['checked_at'] ?? null, 'found' => 0];
        Cache::put(self::STATE_KEY.$profile->id, $state, self::CHECKING_TTL);

        ProfileBackfillPipeline::dispatch((int) $profile->id)->onQueue(self::QUEUE);

        return self::present($profile, $state);
    }

    public static function meta(Profile $profile): ?array
    {
        if (! self::enabled() || ! self::eligible($profile)) {
            return null;
        }

        $state = self::state((int) $profile->id);

        return $state === null ? null : self::present($profile, $state);
    }

    public static function followed(int|string $followerId, int|string $followingId): void
    {
        if (! self::enabled()) {
            return;
        }

        $profiles = Profile::query()->whereKey([$followerId, $followingId])->get()->keyBy(fn (Profile $profile) => (string) $profile->id);
        $follower = $profiles->get((string) $followerId);
        $following = $profiles->get((string) $followingId);

        if (! $follower || ! $following || $follower->domain !== null || $following->domain === null) {
            return;
        }

        self::queue($following);
    }

    public static function allowed(int $viewerId): bool
    {
        return FetchQuota::take(
            self::QUOTA_KEY.$viewerId,
            (int) config('federation.activitypub.profile_backfill.user_hourly'),
            (int) config('federation.activitypub.profile_backfill.user_daily'),
        ) === null;
    }

    public static function hostAllowed(string $host): bool
    {
        return FetchQuota::take(
            self::HOST_KEY.$host,
            (int) config('federation.activitypub.profile_backfill.host_hourly'),
            (int) config('federation.activitypub.profile_backfill.host_daily'),
        ) === null;
    }

    public static function finish(int $profileId, int $found): void
    {
        Cache::put(self::STATE_KEY.$profileId, [
            'state' => self::DONE,
            'checked_at' => now()->toIso8601String(),
            'found' => $found,
        ], self::DONE_TTL);
    }

    private static function state(int $profileId): ?array
    {
        $state = Cache::get(self::STATE_KEY.$profileId);

        if (! is_array($state) || ! in_array($state['state'] ?? null, [self::CHECKING, self::DONE], true)) {
            return null;
        }

        return [
            'state' => $state['state'],
            'checked_at' => is_string($state['checked_at'] ?? null) ? $state['checked_at'] : null,
            'found' => (int) ($state['found'] ?? 0),
        ];
    }

    private static function due(array $state): bool
    {
        if ($state['state'] === self::CHECKING) {
            return false;
        }

        $cooldown = max(300, (int) config('federation.activitypub.profile_backfill.cooldown'));

        return $state['checked_at'] === null || Carbon::parse($state['checked_at'])->lte(now()->subSeconds($cooldown));
    }

    private static function present(Profile $profile, array $state): array
    {
        return [
            'state' => $state['state'],
            'host' => (string) self::host($profile),
            'checked_at' => $state['checked_at'],
            'found' => $state['found'],
        ];
    }
}
