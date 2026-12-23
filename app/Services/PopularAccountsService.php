<?php

namespace App\Services;

use App\Services\Federation\FederationPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PopularAccountsService
{
    public const POOL_KEY = 'pf:services:popular-accounts:pool:v2';

    public const POOL_TTL = 14400;

    public const POOL_SIZE = 200;

    public const REMOTE_POOL_SIZE = 100;

    public const REMOTE_SOFTWARE = 'pixelfed';

    public static function pool(): array
    {
        return Cache::remember(self::POOL_KEY, self::POOL_TTL, function (): array {
            $unlisted = self::unlistedDomains();

            $local = self::base()
                ->whereNull('domain')
                ->orderByDesc('followers_count')
                ->orderByDesc('id')
                ->limit(self::POOL_SIZE)
                ->get();

            $remote = FederationPolicy::scope(self::base(), 'domain')
                ->whereIn('domain', DB::table('instances')->where('software', self::REMOTE_SOFTWARE)->select('domain'))
                ->when($unlisted !== [], fn ($q) => $q->whereNotIn('domain', $unlisted))
                ->orderByDesc('followers_count')
                ->orderByDesc('id')
                ->limit(self::REMOTE_POOL_SIZE)
                ->get();

            return [
                ...$local->map(fn ($profile): array => self::entry($profile, 0))->all(),
                ...$remote->map(fn ($profile): array => self::entry($profile, 1))->all(),
            ];
        });
    }

    protected static function base(): Builder
    {
        return DB::table('profiles')
            ->select('id', 'domain', 'followers_count')
            ->where('is_private', false)
            ->whereNull('status')
            ->where(fn ($q) => MemberRoleService::excludeFrom($q, 'discover', 'profiles.id'));
    }

    protected static function entry(object $profile, int $tier): array
    {
        return [
            'id' => (int) $profile->id,
            'domain' => $profile->domain === null ? null : FederationPolicy::normalize($profile->domain),
            'followers_count' => (int) $profile->followers_count,
            'tier' => $tier,
        ];
    }

    public static function candidates(int $profileId): array
    {
        $pool = self::pool();
        $ids = array_column($pool, 'id');

        if ($ids === []) {
            return [];
        }

        $following = DB::table('followers')
            ->where('profile_id', $profileId)
            ->whereIn('following_id', $ids)
            ->pluck('following_id')
            ->all();

        $requested = DB::table('follow_requests')
            ->where('follower_id', $profileId)
            ->whereIn('following_id', $ids)
            ->pluck('following_id')
            ->all();

        $excluded = array_flip(array_map('intval', array_merge(
            [$profileId],
            $following,
            $requested,
            UserFilterService::filters($profileId),
            SuggestionDismissalService::ids($profileId),
            (array) AdminShadowFilterService::getHideFromPublicFeedsList(),
            SensitiveProfileService::ids()
        )));

        $hidden = FederationPolicy::set(array_merge(
            (array) UserFilterService::domainBlocks($profileId),
            self::unlistedDomains()
        ));

        $allowed = FederationPolicy::gate();

        return array_values(array_filter(
            $pool,
            fn (array $profile): bool => ! isset($excluded[$profile['id']])
                && ($profile['domain'] === null || (! isset($hidden[$profile['domain']]) && $allowed($profile['domain'])))
        ));
    }

    public static function forget(): void
    {
        Cache::forget(self::POOL_KEY);
    }

    protected static function unlistedDomains(): array
    {
        return array_values(array_filter((array) InstanceService::getUnlistedDomains(), 'is_string'));
    }
}
