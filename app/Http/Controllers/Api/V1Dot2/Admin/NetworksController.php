<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\RegistrationBlock;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\StaffService;
use App\Services\IpDataService;
use App\Services\RegistrationBlockService;
use App\Util\Database\DatabaseDriver;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class NetworksController extends AdminApiController
{
    public const RANGES = ['7', '30', '90', 'all'];

    private const PER_PAGE = 25;

    private const REMOVED = 'case when users.status is not null or users.delete_after is not null then 1 else 0 end';

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        $data = $request->validate([
            'range' => ['sometimes', Rule::in(self::RANGES)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
            'limit' => 'sometimes|integer|min:1|max:'.self::PER_PAGE,
        ]);

        return $this->json($this->listing(
            $data['range'] ?? '30',
            trim((string) ($data['q'] ?? '')),
            (int) ($data['page'] ?? 1),
            (int) ($data['limit'] ?? self::PER_PAGE),
            StaffService::can($actor, 'signups')
        ));
    }

    public function countries(Request $request): JsonResponse
    {
        $this->staff($request, 'users.view');

        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
        ]);

        return $this->json(['data' => $this->countryList(trim((string) ($data['q'] ?? '')))]);
    }

    public function show(Request $request, $asn): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        $asn = RegistrationBlockService::normalizeAsn((string) $asn);
        abort_unless($asn !== null, 404);

        $detail = $this->detail($asn, StaffService::can($actor, 'signups'));
        abort_unless($detail !== null, 404);

        return $this->json($detail);
    }

    protected function listing(string $range, string $q, int $page, int $limit, bool $canBlock): array
    {
        $query = $this->signups($range)->whereNotNull('users.signup_asn');

        if ($q !== '') {
            $asn = RegistrationBlockService::normalizeAsn($q);
            $query = $asn !== null
                ? $query->where('users.signup_asn', $asn)
                : $query->whereIn('users.signup_asn', $this->asnsMatching($q));
        }

        $total = (int) (clone $query)->distinct()->count('users.signup_asn');

        $rows = $query
            ->select('users.signup_asn')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum('.self::REMOVED.') as removed')
            ->selectRaw('max(users.created_at) as last_signup_at')
            ->groupBy('users.signup_asn')
            ->orderByDesc('total')
            ->orderBy('users.signup_asn')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $asns = $rows->pluck('signup_asn')->map(fn ($asn) => (int) $asn)->all();
        $info = $this->asnInfo($asns);
        $rules = $this->rules($asns);

        return [
            'data' => $rows->map(function ($row) use ($info, $rules) {
                $asn = (int) $row->signup_asn;
                $total = (int) $row->total;
                $removed = (int) $row->removed;

                return $this->describe($asn, $info[$asn] ?? null) + [
                    'total' => $total,
                    'active' => max(0, $total - $removed),
                    'removed' => $removed,
                    'last_signup_at' => $row->last_signup_at ? now()->parse($row->last_signup_at)->toJSON() : null,
                    'rule' => isset($rules[$asn]) ? $this->ruleState($rules[$asn]) : null,
                ];
            })->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'has_more' => $page * $limit < $total,
            ],
            'summary' => $this->summary($range),
            'can' => ['block' => $canBlock],
        ];
    }

    protected function countryList(string $q): array
    {
        $query = $this->signups('all')->whereNotNull('users.signup_country');

        if ($q !== '') {
            $query->whereIn('users.signup_country', $this->countriesMatching($q));
        }

        $rows = $query
            ->select('users.signup_country')
            ->selectRaw('count(*) as total')
            ->groupBy('users.signup_country')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $labels = IpDataService::countryLabels($rows->pluck('signup_country')->all());

        return $rows->map(fn ($row) => [
            'code' => strtoupper((string) $row->signup_country),
            'name' => $labels[strtoupper((string) $row->signup_country)] ?? null,
            'total' => (int) $row->total,
        ])->values()->all();
    }

    protected function detail(int $asn, bool $canBlock): ?array
    {
        $info = $this->asnInfo([$asn])[$asn] ?? null;
        $rule = $this->rules([$asn])[$asn] ?? null;

        $totals = DB::table('users')
            ->where('signup_asn', $asn)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum('.self::REMOVED.') as removed')
            ->selectRaw('sum(case when users.created_at >= ? then 1 else 0 end) as week', [now()->subDays(7)])
            ->selectRaw('sum(case when users.created_at >= ? then 1 else 0 end) as month', [now()->subDays(30)])
            ->selectRaw('min(users.created_at) as first_signup_at')
            ->selectRaw('max(users.created_at) as last_signup_at')
            ->first();

        $total = (int) ($totals->total ?? 0);

        if (! $info && ! $rule && $total === 0) {
            return null;
        }

        $removed = (int) ($totals->removed ?? 0);

        return $this->describe($asn, $info) + [
            'country' => $this->country($info->country_code ?? null),
            'known' => $info !== null,
            'signups' => [
                'total' => $total,
                'active' => max(0, $total - $removed),
                'removed' => $removed,
                'week' => (int) ($totals->week ?? 0),
                'month' => (int) ($totals->month ?? 0),
                'first_at' => ($totals->first_signup_at ?? null) ? now()->parse($totals->first_signup_at)->toJSON() : null,
                'last_at' => ($totals->last_signup_at ?? null) ? now()->parse($totals->last_signup_at)->toJSON() : null,
            ],
            'series' => $this->series($asn),
            'stopped' => $this->stopped($asn),
            'countries' => $this->signupCountries($asn),
            'rule' => $rule ? ($canBlock ? AdminPresenter::signupRules([$rule])[0] : $this->ruleState($rule)) : null,
            'ip_data' => IpDataService::available(),
            'can' => ['block' => $canBlock],
        ];
    }

    protected function signups(string $range): Builder
    {
        return DB::table('users')
            ->when($range !== 'all', fn ($w) => $w->where('users.created_at', '>=', now()->subDays((int) $range)->startOfDay()));
    }

    /**
     * @return list<int>
     */
    protected function asnsMatching(string $q): array
    {
        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';
        $like = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        try {
            return DB::table('ip_asns')
                ->where(fn ($w) => $w
                    ->whereRaw("org {$operator} ? ESCAPE '!'", [$like])
                    ->orWhereRaw("name {$operator} ? ESCAPE '!'", [$like])
                    ->orWhereRaw("domain {$operator} ? ESCAPE '!'", [$like]))
                ->limit(500)
                ->pluck('asn')
                ->map(fn ($asn) => (int) $asn)
                ->all() ?: [0];
        } catch (Throwable) {
            return [0];
        }
    }

    /**
     * @return list<string>
     */
    protected function countriesMatching(string $q): array
    {
        if (strlen($q) === 2 && ctype_alpha($q)) {
            return [strtoupper($q)];
        }

        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';
        $like = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        try {
            return DB::table('ip_countries')
                ->whereRaw("name {$operator} ? ESCAPE '!'", [$like])
                ->limit(50)
                ->pluck('code')
                ->map(fn ($code) => strtoupper((string) $code))
                ->all() ?: ['--'];
        } catch (Throwable) {
            return ['--'];
        }
    }

    /**
     * @param  list<int>  $asns
     * @return array<int, object>
     */
    protected function asnInfo(array $asns): array
    {
        if (! $asns) {
            return [];
        }

        try {
            return DB::table('ip_asns')
                ->whereIn('asn', $asns)
                ->get(['asn', 'name', 'org', 'domain', 'country_code'])
                ->keyBy(fn ($row) => (int) $row->asn)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  list<int>  $asns
     * @return array<int, RegistrationBlock>
     */
    protected function rules(array $asns): array
    {
        if (! $asns) {
            return [];
        }

        return RegistrationBlock::query()
            ->where('type', 'asn')
            ->whereIn('pattern', array_map('strval', $asns))
            ->get()
            ->keyBy(fn (RegistrationBlock $rule) => (int) $rule->pattern)
            ->all();
    }

    protected function describe(int $asn, ?object $info): array
    {
        $org = $info->org ?? null;
        $name = $info->name ?? null;

        return [
            'asn' => $asn,
            'name' => $name,
            'org' => $org,
            'label' => $org ?: $name,
            'domain' => $info->domain ?? null,
            'country_code' => $info->country_code ?? null,
        ];
    }

    protected function ruleState(RegistrationBlock $rule): array
    {
        return [
            'id' => (string) $rule->id,
            'status' => $rule->status(),
            'block_logins' => (bool) $rule->block_logins,
        ];
    }

    protected function country(?string $code): ?array
    {
        if (! $code) {
            return null;
        }

        $code = strtoupper($code);

        return ['code' => $code, 'name' => IpDataService::countryLabels([$code])[$code] ?? $code];
    }

    protected function summary(string $range): array
    {
        return Cache::remember('pf:admin:networks:summary:v1:'.$range, 300, function () use ($range) {
            $row = $this->signups($range)
                ->selectRaw('count(*) as total')
                ->selectRaw('sum(case when users.signup_asn is null then 1 else 0 end) as unknown')
                ->first();

            return [
                'range' => $range,
                'signups' => (int) ($row->total ?? 0),
                'unknown' => (int) ($row->unknown ?? 0),
                'networks' => (int) $this->signups($range)->whereNotNull('users.signup_asn')->distinct()->count('users.signup_asn'),
                'ip_data' => IpDataService::available(),
            ];
        });
    }

    protected function series(int $asn): array
    {
        $counts = DB::table('users')
            ->where('signup_asn', $asn)
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy(DB::raw('date(created_at)'))
            ->pluck('total', 'day')
            ->mapWithKeys(fn ($total, $day) => [substr((string) $day, 0, 10) => (int) $total])
            ->all();

        $out = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $out[] = ['date' => $day, 'count' => (int) ($counts[$day] ?? 0)];
        }

        return $out;
    }

    protected function stopped(int $asn): array
    {
        $since = now()->subDays(29)->toDateString();

        try {
            $base = DB::table('registration_block_daily')->where('asn', $asn)->where('day', '>=', $since);

            return [
                'signups' => (int) (clone $base)->where('is_login', false)->sum('hits'),
                'logins' => (int) (clone $base)->where('is_login', true)->sum('hits'),
            ];
        } catch (Throwable) {
            return ['signups' => 0, 'logins' => 0];
        }
    }

    protected function signupCountries(int $asn): array
    {
        $rows = DB::table('users')
            ->where('signup_asn', $asn)
            ->whereNotNull('signup_country')
            ->select('signup_country')
            ->selectRaw('count(*) as total')
            ->groupBy('signup_country')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $labels = IpDataService::countryLabels($rows->pluck('signup_country')->all());

        return $rows->map(fn ($row) => [
            'code' => strtoupper((string) $row->signup_country),
            'name' => $labels[strtoupper((string) $row->signup_country)] ?? null,
            'total' => (int) $row->total,
        ])->values()->all();
    }
}
