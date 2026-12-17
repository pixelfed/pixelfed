<?php

namespace App\Services;

use App\Services\Federation\FederationPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PopularAccountsService
{
    public const POOL_KEY = 'pf:services:popular-accounts:pool:v1';

    public const POOL_TTL = 14400;

    public const POOL_SIZE = 200;

    public static function pool(): array
    {
        return Cache::remember(self::POOL_KEY, self::POOL_TTL, function (): array {
            $unlisted = self::unlistedDomains();

            $query = DB::table('profiles')
                ->select('id', 'domain', 'followers_count')
                ->where('is_private', false)
                ->whereNull('status')
                ->where(fn ($q) => MemberRoleService::excludeFrom($q, 'discover', 'profiles.id'))
                ->when($unlisted !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('domain')->orWhereNotIn('domain', $unlisted)));

            return FederationPolicy::scope($query, 'domain')
                ->orderByDesc('followers_count')
                ->orderByDesc('id')
                ->limit(self::POOL_SIZE)
                ->get()
                ->map(fn ($profile): array => [
                    'id' => (int) $profile->id,
                    'domain' => $profile->domain === null ? null : FederationPolicy::normalize($profile->domain),
                    'followers_count' => (int) $profile->followers_count,
                ])
                ->all();
        });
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
            (array) AdminShadowFilterService::getHideFromPublicFeedsList()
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
