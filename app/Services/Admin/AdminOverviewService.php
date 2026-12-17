<?php

namespace App\Services\Admin;

use App\Models\AccountInterstitial;
use App\Models\AccountSuspensionAppeal;
use App\Models\Contact;
use App\Models\CuratedRegister;
use App\Models\FailedJob;
use App\Models\Instance;
use App\Models\OauthApp;
use App\Models\RegistrationBlock;
use App\Models\Report;
use App\Models\Status;
use App\Models\User;
use App\Services\AdminStatsService;
use App\Services\DeliveryHostService;
use App\Services\IpDataService;
use App\Services\OauthAppService;
use App\Services\SnowflakeService;
use App\Services\StatusService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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

    private const COUNTS_KEY = 'pf:admin:overview:counts:v1';

    private const SECTIONS_KEY = 'pf:admin:overview:sections:v1';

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
        ]);

        return array_filter($all, fn ($value, $key) => in_array(self::COUNT_AREAS[$key], $areas, true)
            && ($key !== 'apps' || $value > 0 || OauthAppService::review()), ARRAY_FILTER_USE_BOTH);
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
        $all = Cache::remember(self::SECTIONS_KEY, 120, fn () => [
            'people' => self::people(),
            'posts' => self::posts(),
            'servers' => self::servers(),
            'networks' => self::networks(),
            'signups' => self::signups(),
            'queues' => self::queues(),
            'storage' => self::storage(),
        ]);

        $all['server'] = [
            'version' => (string) config('pixelfed.version'),
            'registration' => self::registration(),
        ];

        return array_filter($all, fn ($value, $key) => in_array(self::SECTION_AREAS[$key], $areas, true), ARRAY_FILTER_USE_BOTH);
    }

    public static function forgetSections(): void
    {
        Cache::forget(self::SECTIONS_KEY);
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

        return [
            'per_minute' => $perMinute,
            'failed' => FailedJob::where('failed_at', '>=', now()->subHour())->count(),
        ];
    }

    protected static function storage(): array
    {
        try {
            $stats = AdminStatsService::storage();
        } catch (Throwable) {
            return ['local' => null, 'remote' => null];
        }

        return [
            'local' => isset($stats['media']['local_sum']) ? (int) $stats['media']['local_sum'] : null,
            'remote' => isset($stats['media']['cloud_sum']) ? (int) $stats['media']['cloud_sum'] : null,
        ];
    }
}
