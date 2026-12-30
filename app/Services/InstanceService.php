<?php

namespace App\Services;

use App\Models\Instance;
use App\Support\MemoryLimit;
use App\Util\Media\Blurhash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class InstanceService
{
    const CACHE_KEY_BY_DOMAIN = 'pf:services:instance:by_domain:';

    const CACHE_KEY_BANNED_DOMAINS = 'instances:banned:domains';

    const CACHE_KEY_UNLISTED_DOMAINS = 'instances:unlisted:domains';

    const CACHE_KEY_NSFW_DOMAINS = 'instances:auto_cw:domains';

    const CACHE_KEY_ALLOWED_DOMAINS = 'instances:allowed:domains';

    const CACHE_KEY_STATS = 'pf:services:instances:stats';

    const CACHE_KEY_TOTAL_POSTS = 'pf:services:instances:self:total-posts';

    const CACHE_KEY_BANNER_BLURHASH = 'pf:services:instance:header-blurhash:v1';

    const CACHE_KEY_API_PEERS_LIST = 'pf:services:instance:api:peers:list:v0';

    const SEEN_KEY = 'pf:services:instance:seen:';

    const SEEN_TTL = 3600;

    public function __construct()
    {
        MemoryLimit::raise(config('pixelfed.memory_limit', '1024M'));
    }

    public static function getByDomain($domain)
    {
        return Cache::remember(self::CACHE_KEY_BY_DOMAIN.$domain, 3600, function () use ($domain) {
            $instance = Instance::whereDomain($domain)->first();

            return $instance ? $instance->toArray() : null;
        });
    }

    public static function getBannedDomains()
    {
        return Cache::remember(self::CACHE_KEY_BANNED_DOMAINS, 1209600, function () {
            return Instance::whereBanned(true)->pluck('domain')->toArray();
        });
    }

    public static function getUnlistedDomains()
    {
        return Cache::remember(self::CACHE_KEY_UNLISTED_DOMAINS, 1209600, function () {
            return Instance::whereUnlisted(true)->pluck('domain')->toArray();
        });
    }

    public static function getNsfwDomains()
    {
        return Cache::remember(self::CACHE_KEY_NSFW_DOMAINS, 1209600, function () {
            return Instance::whereAutoCw(true)->pluck('domain')->toArray();
        });
    }

    public static function getAllowedDomains(): array
    {
        return Cache::remember(self::CACHE_KEY_ALLOWED_DOMAINS, 1209600, function () {
            return Instance::query()
                ->where('allowlisted', true)
                ->where('banned', false)
                ->orderBy('domain')
                ->get(['domain', 'allow_subdomains'])
                ->map(fn (Instance $instance) => [
                    'domain' => strtolower((string) $instance->domain),
                    'subdomains' => (bool) $instance->allow_subdomains,
                ])
                ->values()
                ->all();
        });
    }

    public static function software($domain)
    {
        $key = 'instances:software:'.strtolower($domain);

        return Cache::remember($key, 86400, function () use ($domain) {
            $instance = Instance::whereDomain($domain)->first();
            if (! $instance) {
                return;
            }

            return $instance->software;
        });
    }

    public static function stats()
    {
        return Cache::remember(self::CACHE_KEY_STATS, 86400, function () {
            return [
                'total_count' => Instance::count(),
                'new_count' => Instance::where('created_at', '>', now()->subDays(14))->count(),
                'banned_count' => Instance::whereBanned(true)->count(),
                'nsfw_count' => Instance::whereAutoCw(true)->count(),
            ];
        });
    }

    public static function refresh()
    {
        Cache::forget(self::CACHE_KEY_BANNED_DOMAINS);
        Cache::forget(self::CACHE_KEY_UNLISTED_DOMAINS);
        Cache::forget(self::CACHE_KEY_NSFW_DOMAINS);
        Cache::forget(self::CACHE_KEY_ALLOWED_DOMAINS);
        Cache::forget(self::CACHE_KEY_STATS);
        Cache::forget(self::CACHE_KEY_API_PEERS_LIST);
        PopularAccountsService::forget();

        self::getBannedDomains();
        self::getUnlistedDomains();
        self::getNsfwDomains();

        return true;
    }

    public static function forgetDomain(string $domain): void
    {
        $domain = strtolower($domain);
        Cache::forget(self::CACHE_KEY_BY_DOMAIN.$domain);
        Cache::forget('instances:software:'.$domain);
    }

    public static function seen(mixed $actor): void
    {
        if (is_array($actor)) {
            $actor = $actor['id'] ?? null;
        }

        $domain = is_string($actor) ? DeliveryHostService::domain($actor) : null;

        if (! $domain) {
            return;
        }

        try {
            if (! Cache::add(self::SEEN_KEY.$domain, 1, self::SEEN_TTL)) {
                return;
            }

            Instance::query()->where('domain', $domain)->update(['last_seen_at' => now()]);
        } catch (Throwable) {
        }
    }

    public static function totalLocalStatuses()
    {
        if (config('instance.enable_cc')) {
            return config_cache('instance.stats.total_local_posts');
        }

        return Cache::remember(self::CACHE_KEY_TOTAL_POSTS, now()->addHour(), function () {
            return DB::table('statuses')
                ->whereNull('deleted_at')
                ->where('local', true)
                ->whereNot('type', 'share')
                ->count();
        });
    }

    public static function headerBlurhash()
    {
        return Cache::rememberForever(self::CACHE_KEY_BANNER_BLURHASH, function () {
            if (str_ends_with(config_cache('app.banner_image'), 'headers/default.jpg')) {
                return 'UzJR]l{wHZRjM}R%XRkCH?X9xaWEjZj]kAjt';
            }
            $cached = config_cache('instance.banner.blurhash');

            if ($cached) {
                return $cached;
            }

            $file = config_cache('app.banner_image') ?? url(Storage::url('public/headers/default.jpg'));

            // Goes through the configured image driver (and a downscaled sample)
            // rather than raw GD calls at full resolution, so this no longer
            // fatals on hosts that run vips without ext-gd.
            $contents = @file_get_contents($file);
            $blurhash = $contents ? Blurhash::fromBinary($contents) : null;
            if (! $blurhash) {
                return 'UzJR]l{wHZRjM}R%XRkCH?X9xaWEjZj]kAjt';
            }

            ConfigCacheService::put('instance.banner.blurhash', $blurhash);

            return $blurhash;
        });
    }
}
