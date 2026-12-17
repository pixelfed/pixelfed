<?php

namespace App\Services\Federation;

use App\Models\Instance;
use App\Services\ConfigCacheService;
use App\Services\InstanceService;
use App\Services\Internal\BeagleService;
use App\Services\NetworkTimelineService;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class IslandService
{
    public const SAMPLE = 8;

    public const SEED_MAX = 5000;

    private const FOLLOWERS_KEY = 'pf:federation:island:followers:v1';

    private const FOLLOWING_KEY = 'pf:federation:island:following:v1';

    private const TTL = 600;

    public static function managed(): bool
    {
        return ! config('instance.enable_cc');
    }

    public static function preview(): array
    {
        $followers = self::cut(self::followerCounts());
        $following = self::cut(self::followingCounts());
        $seed = self::seedCounts($followers['domains'], $following['domains']);

        return [
            'enabled' => FederationPolicy::island(),
            'federating' => FederationPolicy::federating(),
            'managed' => self::managed(),
            'allowed' => count(InstanceService::getAllowedDomains()),
            'followers' => ['accounts' => $followers['accounts'], 'servers' => count($followers['domains'])],
            'following' => ['accounts' => $following['accounts'], 'servers' => count($following['domains'])],
            'seed' => [
                'servers' => count($seed),
                'sample' => array_map(
                    fn (string $domain, int $accounts) => ['domain' => $domain, 'accounts' => $accounts],
                    array_slice(array_keys($seed), 0, self::SAMPLE),
                    array_slice(array_values($seed), 0, self::SAMPLE),
                ),
            ],
        ];
    }

    public static function seed(): array
    {
        $domains = array_slice(array_keys(self::seedCounts(
            self::cut(self::followerCounts())['domains'],
            self::cut(self::followingCounts())['domains'],
        )), 0, self::SEED_MAX);

        $existing = [];

        foreach (array_chunk($domains, 500) as $chunk) {
            Instance::query()->whereIn('domain', $chunk)->get()->each(function (Instance $instance) use (&$existing) {
                $existing[strtolower($instance->domain)] = $instance;
            });
        }

        $allowed = [];

        foreach ($domains as $domain) {
            $instance = $existing[$domain] ?? null;

            if ($instance && ($instance->banned || $instance->allowlisted)) {
                continue;
            }

            if (! $instance) {
                $instance = new Instance;
                $instance->domain = $domain;
                $instance->manually_added = true;
            }

            $instance->allowlisted = true;
            $instance->save();
            InstanceService::forgetDomain($domain);
            $allowed[] = $domain;
        }

        InstanceService::refresh();

        return $allowed;
    }

    public static function set(bool $enabled): void
    {
        ConfigCacheService::put(FederationPolicy::ISLAND_KEY, $enabled);
        InstanceService::refresh();
        Cache::forget(BeagleService::DISCOVER_POSTS_CACHE_KEY);

        try {
            NetworkTimelineService::warmCache(true);
        } catch (Throwable) {
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::FOLLOWERS_KEY);
        Cache::forget(self::FOLLOWING_KEY);
    }

    public static function followerCounts(): array
    {
        return Cache::remember(self::FOLLOWERS_KEY, self::TTL, fn () => self::counts('followers.profile_id', 'followers.local_following'));
    }

    public static function followingCounts(): array
    {
        return Cache::remember(self::FOLLOWING_KEY, self::TTL, fn () => self::counts('followers.following_id', 'followers.local_profile'));
    }

    public static function cut(array $counts, ?Closure $open = null, ?Closure $island = null): array
    {
        $open ??= FederationPolicy::gate(false);
        $island ??= FederationPolicy::gate(true);
        $domains = [];
        $accounts = 0;

        foreach ($counts as $domain => $total) {
            $domain = FederationPolicy::normalize((string) $domain);

            if ($domain === '' || ! $open($domain) || $island($domain)) {
                continue;
            }

            $domains[$domain] = ($domains[$domain] ?? 0) + (int) $total;
            $accounts += (int) $total;
        }

        arsort($domains);

        return ['domains' => $domains, 'accounts' => $accounts];
    }

    public static function seedCounts(array ...$groups): array
    {
        $seed = [];

        foreach ($groups as $domains) {
            foreach ($domains as $domain => $accounts) {
                $seed[$domain] = ($seed[$domain] ?? 0) + (int) $accounts;
            }
        }

        uksort($seed, fn ($a, $b) => [$seed[$b], $a] <=> [$seed[$a], $b]);

        return $seed;
    }

    private static function counts(string $remote, string $localFlag): array
    {
        return DB::table('followers')
            ->join('profiles', 'profiles.id', '=', $remote)
            ->where($localFlag, true)
            ->whereNotNull('profiles.domain')
            ->groupBy('profiles.domain')
            ->selectRaw('profiles.domain as domain, count(distinct '.$remote.') as total')
            ->pluck('total', 'domain')
            ->mapWithKeys(fn ($total, $domain) => [strtolower((string) $domain) => (int) $total])
            ->all();
    }
}
