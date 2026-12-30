<?php

namespace App\Services\Admin;

use App\Jobs\AdminPipeline\RefreshAdminOverview;
use App\Jobs\AdminPipeline\RefreshAdminStorage;
use App\Models\AccountInterstitial;
use App\Models\AccountSuspensionAppeal;
use App\Models\Contact;
use App\Models\CuratedRegister;
use App\Models\FailedJob;
use App\Models\Instance;
use App\Models\OauthApp;
use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\RegistrationBlock;
use App\Models\Report;
use App\Models\Status;
use App\Models\User;
use App\Services\DeliveryHostService;
use App\Services\IpDataService;
use App\Services\OauthAppService;
use App\Services\SnowflakeService;
use App\Services\StatusService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\MetricsRepository;
use Throwable;

class AdminOverviewService
{
    public const COUNT_AREAS = [
        'reports' => 'reports',
        'autospam' => 'autospam',
        'appeals' => 'appeals',
        'messages' => 'messages',
        'onboarding' => 'onboarding',
        'email' => 'users.act',
        'apps' => 'apps',
        'places' => 'places',
    ];

    public const SECTION_AREAS = [
        'people' => 'users.view',
        'posts' => 'posts',
        'servers' => 'servers',
        'networks' => 'signups',
        'signups' => 'signups',
        'queues' => 'queues',
        'storage' => 'settings',
        'server' => 'settings',
    ];

    public const FRESH_SECONDS = 600;

    public const STORAGE_FRESH_SECONDS = 302400;

    public const STORAGE_CHUNK = 250000;

    public const STORAGE_RUN_SECONDS = 60;

    public const FAILED_CAP = 10000;

    private const COUNTS_KEY = 'pf:admin:overview:counts:v1';

    private const SECTIONS_KEY = 'pf:admin:overview:sections:v2';

    private const FRESH_KEY = 'pf:admin:overview:fresh:v2';

    private const REFRESHING_KEY = 'pf:admin:overview:refreshing:v2';

    private const STORAGE_KEY = 'pf:admin:overview:storage:v2';

    private const STORAGE_FRESH_KEY = 'pf:admin:overview:storage-fresh:v2';

    private const STORAGE_RUNNING_KEY = 'pf:admin:overview:storage-running:v2';

    private const STORAGE_SCAN_KEY = 'pf:admin:overview:storage-scan:v2';

    private const STORAGE_LOCK_KEY = 'pf:admin:overview:storage-lock:v2';

    public static function counts(array $areas): array
    {
        $all = Cache::remember(self::COUNTS_KEY, 30, fn () => [
            'reports' => Report::whereNull('admin_seen')->count(),
            'autospam' => AccountInterstitial::whereType('post.autospam')->whereNull('appeal_handled_at')->count(),
            'appeals' => AccountInterstitial::whereNotNull('appeal_requested_at')->whereNull('appeal_handled_at')->count()
                + AccountSuspensionAppeal::query()->where('status', AccountSuspensionAppeal::OPEN)->count(),
            'messages' => Contact::whereNull('read_at')->count(),
            'onboarding' => self::onboardingCount(),
            'email' => self::emailCount(),
            'apps' => self::appsCount(),
            'places' => self::placesCount(),
        ]);

        return array_filter($all, fn ($value, $key) => in_array(self::COUNT_AREAS[$key], $areas, true)
            && ($key !== 'apps' || $value > 0 || OauthAppService::review()), ARRAY_FILTER_USE_BOTH);
    }

    protected static function placesCount(): int
    {
        try {
            return Place::query()->where('source', Place::COMMUNITY)->where('status', Place::PENDING)->count()
                + PlaceSuggestion::query()->where('status', PlaceSuggestion::OPEN)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    protected static function appsCount(): int
    {
        try {
            return OauthApp::query()->where('status', OauthApp::PENDING)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    public static function forgetCounts(): void
    {
        Cache::forget(self::COUNTS_KEY);
    }

    public static function sections(array $areas): array
    {
        if (! Cache::has(self::FRESH_KEY)) {
            self::refreshSections();
        }

        $storage = in_array(self::SECTION_AREAS['storage'], $areas, true);

        if ($storage && ! Cache::has(self::STORAGE_FRESH_KEY)) {
            self::refreshStorage();
        }

        $cached = Cache::get(self::SECTIONS_KEY);
        $data = is_array($cached) && is_array($cached['data'] ?? null) ? $cached['data'] : [];
        $all = [];

        foreach (array_keys(self::builders()) as $key) {
            $all[$key] = $data[$key] ?? null;
        }

        $all['storage'] = $storage ? self::storage() : null;
        $all['server'] = [
            'version' => (string) config('pixelfed.version'),
            'registration' => self::registration(),
        ];

        return array_filter($all, fn ($value, $key) => in_array(self::SECTION_AREAS[$key], $areas, true), ARRAY_FILTER_USE_BOTH) + [
            'updated_at' => is_array($cached) ? ($cached['updated_at'] ?? null) : null,
            'refreshing' => Cache::has(self::REFRESHING_KEY) || ($storage && Cache::has(self::STORAGE_RUNNING_KEY)),
        ];
    }

    public static function forgetSections(): void
    {
        Cache::forget(self::FRESH_KEY);
    }

    public static function refreshSections(): void
    {
        if (Cache::add(self::REFRESHING_KEY, true, self::FRESH_SECONDS)) {
            RefreshAdminOverview::dispatch();
        }
    }

    public static function buildSections(): void
    {
        $cached = Cache::get(self::SECTIONS_KEY);
        $data = is_array($cached) && is_array($cached['data'] ?? null) ? $cached['data'] : [];

        foreach (self::builders() as $key => $builder) {
            try {
                $data[$key] = $builder();
            } catch (Throwable $e) {
                report($e);
            }
        }

        Cache::forever(self::SECTIONS_KEY, ['data' => $data, 'updated_at' => now()->toIso8601String()]);
        Cache::put(self::FRESH_KEY, true, self::FRESH_SECONDS);
        Cache::forget(self::REFRESHING_KEY);
    }

    public static function refreshFailed(): void
    {
        Cache::forget(self::REFRESHING_KEY);
    }

    public static function refreshStorage(): void
    {
        if (Cache::add(self::STORAGE_RUNNING_KEY, true, self::FRESH_SECONDS)) {
            RefreshAdminStorage::dispatch();
        }
    }

    public static function scanStorage(): bool
    {
        if (Cache::has(self::STORAGE_FRESH_KEY)) {
            Cache::forget(self::STORAGE_RUNNING_KEY);

            return true;
        }

        $lock = Cache::lock(self::STORAGE_LOCK_KEY, self::STORAGE_RUN_SECONDS * 3);

        if (! $lock->get()) {
            return true;
        }

        try {
            return self::scanStorageChunks();
        } finally {
            $lock->release();
        }
    }

    protected static function scanStorageChunks(): bool
    {
        $scan = Cache::get(self::STORAGE_SCAN_KEY);

        if (! is_array($scan)) {
            $scan = ['cursor' => 0, 'max' => (int) DB::table('media')->max('id'), 'local' => 0, 'remote' => 0];
        }

        $started = microtime(true);

        while ($scan['cursor'] < $scan['max'] && microtime(true) - $started < self::STORAGE_RUN_SECONDS) {
            $to = min($scan['cursor'] + self::STORAGE_CHUNK, $scan['max']);

            $row = DB::table('media')
                ->where('id', '>', $scan['cursor'])
                ->where('id', '<=', $to)
                ->whereNull('deleted_at')
                ->selectRaw('SUM(CASE WHEN user_id IS NOT NULL THEN size ELSE 0 END) AS local_bytes')
                ->selectRaw('SUM(CASE WHEN user_id IS NULL THEN size ELSE 0 END) AS remote_bytes')
                ->first();

            $scan['local'] += (int) ($row->local_bytes ?? 0);
            $scan['remote'] += (int) ($row->remote_bytes ?? 0);
            $scan['cursor'] = $to;
        }

        if ($scan['cursor'] < $scan['max']) {
            Cache::put(self::STORAGE_SCAN_KEY, $scan, 86400);
            Cache::put(self::STORAGE_RUNNING_KEY, true, self::FRESH_SECONDS);

            return false;
        }

        Cache::forever(self::STORAGE_KEY, [
            'local' => $scan['local'],
            'remote' => $scan['remote'],
            'updated_at' => now()->toIso8601String(),
        ]);
        Cache::put(self::STORAGE_FRESH_KEY, true, self::STORAGE_FRESH_SECONDS);
        Cache::forget(self::STORAGE_SCAN_KEY);
        Cache::forget(self::STORAGE_RUNNING_KEY);

        return true;
    }

    public static function storageFailed(): void
    {
        Cache::forget(self::STORAGE_RUNNING_KEY);
    }

    protected static function builders(): array
    {
        return [
            'people' => fn () => self::people(),
            'posts' => fn () => self::posts(),
            'servers' => fn () => self::servers(),
            'networks' => fn () => self::networks(),
            'signups' => fn () => self::signups(),
            'queues' => fn () => self::queues(),
        ];
    }

    public static function registration(): string
    {
        if ((bool) config_cache('pixelfed.open_registration')) {
            return 'open';
        }

        return (bool) config_cache('instance.curated_registration.enabled') ? 'filtered' : 'closed';
    }

    protected static function onboardingCount(): int
    {
        return CuratedRegister::where('is_rejected', false)
            ->where(fn ($q) => $q->where('user_has_responded', true)->orWhere('is_awaiting_more_info', false))
            ->whereNotNull('email_verified_at')
            ->whereIsClosed(false)
            ->count();
    }

    protected static function emailCount(): int
    {
        try {
            $ids = array_diff(Redis::smembers('email:manual') ?: [], Redis::smembers('email:manual-ignored') ?: []);
        } catch (Throwable) {
            return 0;
        }

        if (! count($ids)) {
            return 0;
        }

        return User::whereIn('profile_id', array_values($ids))->whereNull('email_verified_at')->whereNull('status')->count();
    }

    protected static function people(): array
    {
        $since = now()->subDays(29)->startOfDay();
        $daily = User::where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->all();

        $series = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $series[] = ['date' => $day, 'count' => (int) ($daily[$day] ?? 0)];
        }

        return [
            'total' => User::whereNull('status')->count(),
            'today' => User::where('created_at', '>=', now()->subDay())->count(),
            'week' => User::where('created_at', '>=', now()->subWeek())->count(),
            'active' => User::whereNull('status')->where('last_active_at', '>=', now()->subDays(30))->count(),
            'series' => $series,
        ];
    }

    protected static function posts(): array
    {
        return [
            'total' => (int) StatusService::totalLocalStatuses(),
            'today' => Status::where('id', '>', SnowflakeService::byDate(Carbon::now()->subDay()))
                ->where('local', true)
                ->whereNull('reblog_of_id')
                ->count(),
        ];
    }

    protected static function servers(): array
    {
        return [
            'known' => Instance::count(),
            'paused' => count(DeliveryHostService::unavailable()),
        ];
    }

    protected static function networks(): array
    {
        $week = User::where('created_at', '>=', now()->subWeek())->whereNotNull('signup_asn')->count();

        $items = array_map(fn (array $row) => [
            'asn' => $row['value'],
            'label' => $row['label'],
            'count' => $row['total'],
            'share' => $week ? round($row['total'] / $week * 100) : 0,
        ], IpDataService::topSignups('signup_asn', 7, 5));

        return [
            'total' => $week,
            'items' => $items,
        ];
    }

    protected static function signups(): array
    {
        $rules = RegistrationBlock::query()
            ->enforced()
            ->where('hits', '>', 0)
            ->orderByDesc('hits')
            ->limit(3)
            ->get(['id', 'type', 'match_type', 'pattern', 'hits']);

        return [
            'stopped' => (int) RegistrationBlock::query()->sum('hits'),
            'rules' => $rules->map(fn (RegistrationBlock $rule) => [
                'id' => (string) $rule->id,
                'type' => $rule->type,
                'match_type' => $rule->match_type,
                'pattern' => $rule->pattern,
                'hits' => (int) $rule->hits,
            ])->values()->all(),
        ];
    }

    protected static function queues(): array
    {
        $perMinute = null;

        try {
            if (app()->bound(MetricsRepository::class)) {
                $perMinute = (int) app(MetricsRepository::class)->jobsProcessedPerMinute();
            }
        } catch (Throwable) {
            $perMinute = null;
        }

        $recent = FailedJob::query()->toBase()->select('failed_at')->orderByDesc('id')->limit(self::FAILED_CAP + 1);
        $failed = DB::query()->fromSub($recent, 'recent')->where('failed_at', '>=', now()->subHour())->count();

        return [
            'per_minute' => $perMinute,
            'failed' => min($failed, self::FAILED_CAP),
            'failed_capped' => $failed > self::FAILED_CAP,
        ];
    }

    protected static function storage(): ?array
    {
        $cached = Cache::get(self::STORAGE_KEY);

        if (! is_array($cached)) {
            return null;
        }

        return [
            'local' => (int) ($cached['local'] ?? 0),
            'remote' => (int) ($cached['remote'] ?? 0),
            'updated_at' => $cached['updated_at'] ?? null,
        ];
    }
}
