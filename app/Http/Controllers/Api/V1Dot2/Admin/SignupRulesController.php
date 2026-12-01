<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\IpDataset;
use App\Models\RegistrationBlock;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\StaffService;
use App\Services\IpDataService;
use App\Services\RegistrationBlockExchangeService;
use App\Services\RegistrationBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SignupRulesController extends AdminApiController
{
    public const EXPIRY = ['never', '1h', '24h', '7d', '30d', '90d'];

    public const STATUSES = ['all', 'active', 'expired', 'disabled'];

    private const PER_PAGE = 25;

    private const PATTERN_LIMIT = 500;

    private const SUMMARY_KEY = 'pf:admin:signups:summary:v1';

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'signups');

        $data = $request->validate([
            'type' => ['sometimes', Rule::in(array_merge(['all'], RegistrationBlockService::TYPES))],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'q' => 'sometimes|nullable|string|max:255',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $type = $data['type'] ?? 'all';
        $status = $data['status'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = trim((string) ($data['q'] ?? ''));

        $query = RegistrationBlock::query()
            ->when($type !== 'all', fn ($w) => $w->where('type', $type))
            ->when($status === 'active', fn ($w) => $w->enforced())
            ->when($status === 'disabled', fn ($w) => $w->where('is_active', false))
            ->when($status === 'expired', fn ($w) => $w->where('is_active', true)->whereNotNull('expires_at')->where('expires_at', '<=', now()))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('pattern', 'like', '%'.$q.'%')->orWhere('note', 'like', '%'.$q.'%')));

        $total = (clone $query)->count();
        $rules = $query->orderByDesc('id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get();

        return $this->json([
            'data' => $this->present($rules->all()),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'has_more' => $page * self::PER_PAGE < $total,
            ],
            'summary' => $this->summary($actor),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'signups', true);

        $data = $request->validate([
            'type' => ['required', Rule::in(RegistrationBlockService::TYPES)],
            'match_type' => ['required', Rule::in(RegistrationBlockService::MATCH_TYPES)],
            'patterns' => 'required|string|max:20000',
            'note' => 'nullable|string|max:490',
            'expires' => ['required', Rule::in(self::EXPIRY)],
            'block_logins' => 'sometimes|boolean',
        ]);

        $lines = collect(preg_split('/\r\n|\r|\n/', $data['patterns']) ?: [])
            ->map(fn ($line) => trim((string) $line))
            ->filter(fn ($line) => $line !== '' && ! str_starts_with($line, '#'))
            ->unique()
            ->take(self::PATTERN_LIMIT)
            ->values();

        if ($lines->isEmpty()) {
            return $this->json(['message' => 'Add at least one pattern.', 'errors' => ['patterns' => ['Add at least one pattern.']]], 422);
        }

        $expiresAt = RegistrationBlockService::parseDuration($data['expires']);
        $added = [];
        $rejected = [];

        foreach ($lines as $line) {
            try {
                $added[] = RegistrationBlockService::store(
                    $data['type'],
                    $data['match_type'],
                    $line,
                    $data['note'] ?? null,
                    $expiresAt,
                    $actor->id,
                    array_key_exists('block_logins', $data) ? (bool) $data['block_logins'] : null
                );
            } catch (InvalidArgumentException $e) {
                $rejected[] = ['pattern' => $line, 'error' => $e->getMessage()];
            }
        }

        if ($added) {
            $this->forget();
            $this->audit($actor, 'signup_rule.create', null, null, [
                'type' => $data['type'],
                'count' => count($added),
                'patterns' => array_slice(array_map(fn (RegistrationBlock $rule) => $rule->pattern, $added), 0, 20),
            ]);
        }

        return $this->json([
            'message' => $added ? null : (count($rejected) === 1 ? $rejected[0]['error'] : 'None of these patterns could be added.'),
            'added' => count($added),
            'rules' => $this->present($added),
            'rejected' => array_slice($rejected, 0, 50),
        ], $added ? 201 : 422);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'signups', true);

        $data = $request->validate([
            'is_active' => 'sometimes|boolean',
            'block_logins' => 'sometimes|boolean',
            'note' => 'sometimes|nullable|string|max:490',
        ]);

        $rule = RegistrationBlock::query()->findOrFail((int) $id);

        if (array_key_exists('block_logins', $data) && $data['block_logins'] && ! in_array($rule->type, RegistrationBlockService::LOGIN_TYPES, true)) {
            return $this->json(['message' => 'Only IP, network and country rules can stop sign ins.'], 422);
        }

        $before = ['is_active' => $rule->is_active, 'block_logins' => $rule->block_logins];

        foreach (['is_active', 'block_logins'] as $key) {
            if (array_key_exists($key, $data)) {
                $rule->{$key} = (bool) $data[$key];
            }
        }

        if (array_key_exists('note', $data)) {
            $rule->note = $data['note'] !== null && trim($data['note']) !== '' ? trim($data['note']) : null;
        }

        $rule->save();
        $this->forget();

        $this->audit($actor, 'signup_rule.update', 'signup_rule', $rule->id, [
            'pattern' => $rule->pattern,
            'from' => $before,
            'to' => ['is_active' => $rule->is_active, 'block_logins' => $rule->block_logins],
        ]);

        return $this->json($this->present([$rule])[0]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'signups', true);
        $rule = RegistrationBlock::query()->findOrFail((int) $id);

        $this->audit($actor, 'signup_rule.delete', 'signup_rule', $rule->id, [
            'type' => $rule->type,
            'pattern' => $rule->pattern,
        ]);

        $rule->delete();
        DB::table('registration_block_daily')->where('registration_block_id', $rule->id)->delete();
        $this->forget();

        return $this->json(['deleted' => true]);
    }

    public function test(Request $request): JsonResponse
    {
        $this->staff($request, 'signups');

        $data = $request->validate([
            'ip' => 'sometimes|nullable|string|max:64',
            'email' => 'sometimes|nullable|string|max:255',
            'username' => 'sometimes|nullable|string|max:64',
        ]);

        $ip = ($data['ip'] ?? null) ?: null;
        $email = ($data['email'] ?? null) ?: null;
        $username = ($data['username'] ?? null) ?: null;

        if ($ip === null && $email === null && $username === null) {
            return $this->json(['message' => 'Enter an IP address, email or username to test.'], 422);
        }

        $match = RegistrationBlockService::check($ip, $email, $username, false);
        $login = $ip !== null ? RegistrationBlockService::loginCheck($ip, null, false) : null;
        $network = $ip !== null ? IpDataService::lookup($ip) : null;
        $rule = $match ? RegistrationBlock::find($match['id']) : null;

        return $this->json([
            'blocked' => $match !== null,
            'rule' => $rule ? $this->present([$rule])[0] : null,
            'login_blocked' => $login !== null,
            'network' => $network ? [
                'country' => $network['country']['name'] ?? null,
                'asn' => $network['asn']['number'] ?? null,
                'asn_name' => $network['asn']['org'] ?? ($network['asn']['name'] ?? null),
            ] : null,
        ]);
    }

    public function export(Request $request): Response
    {
        $actor = $this->staff($request, 'signups');

        $data = $request->validate([
            'format' => ['sometimes', Rule::in(RegistrationBlockExchangeService::FORMATS)],
            'notes' => 'sometimes|boolean',
            'inactive' => 'sometimes|boolean',
        ]);

        $format = $data['format'] ?? 'json';
        $payload = RegistrationBlockExchangeService::export(RegistrationBlockService::TYPES, (bool) ($data['notes'] ?? false), (bool) ($data['inactive'] ?? false));
        $body = $format === 'csv' ? RegistrationBlockExchangeService::toCsv($payload) : RegistrationBlockExchangeService::toJson($payload);

        $this->audit($actor, 'signup_rule.export', null, null, ['format' => $format]);

        return response($body, 200, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json',
            'Content-Disposition' => 'attachment; filename="'.RegistrationBlockExchangeService::filename($format).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'signups', true);

        $data = $request->validate([
            'contents' => 'required|string|max:2000000',
            'format' => ['sometimes', 'nullable', Rule::in(RegistrationBlockExchangeService::FORMATS)],
            'types' => 'required|array|min:1',
            'types.*' => [Rule::in(RegistrationBlockService::TYPES)],
            'expires' => ['required', Rule::in(array_merge(['file'], self::EXPIRY))],
            'note' => 'sometimes|nullable|string|max:490',
            'dry_run' => 'sometimes|boolean',
        ]);

        try {
            $rows = RegistrationBlockExchangeService::parse($data['contents'], $data['format'] ?? null);
        } catch (InvalidArgumentException $e) {
            return $this->json(['message' => $e->getMessage()], 422);
        }

        $result = RegistrationBlockExchangeService::import($rows, [
            'types' => $data['types'],
            'expires' => $data['expires'] === 'file' ? false : RegistrationBlockService::parseDuration($data['expires']),
            'note' => $data['note'] ?? null,
            'dry_run' => (bool) ($data['dry_run'] ?? false),
            'created_by' => $actor->id,
        ]);

        $result['invalid'] = array_slice($result['invalid'], 0, 25);
        $result['broad'] = array_slice($result['broad'], 0, 25);

        if (! $result['dry_run'] && $result['added'] > 0) {
            $this->forget();
            $this->audit($actor, 'signup_rule.import', null, null, ['added' => $result['added']]);
        }

        return $this->json($result);
    }

    protected function present(array $rules): array
    {
        if (! $rules) {
            return [];
        }

        $collection = collect($rules);
        $labels = [
            'asn' => IpDataService::asnLabels($collection->where('type', 'asn')->pluck('pattern')->all()),
            'country' => IpDataService::countryLabels($collection->where('type', 'country')->pluck('pattern')->all()),
        ];
        $week = $this->weekHits($collection->pluck('id')->all());
        $creators = User::query()->whereIn('id', $collection->pluck('created_by')->filter()->unique())->pluck('username', 'id');

        return $collection->map(fn (RegistrationBlock $rule) => [
            'id' => (string) $rule->id,
            'type' => $rule->type,
            'match_type' => $rule->match_type,
            'pattern' => $rule->pattern,
            'label' => match ($rule->type) {
                'asn' => $labels['asn'][(int) $rule->pattern] ?? null,
                'country' => $labels['country'][strtoupper($rule->pattern)] ?? null,
                default => null,
            },
            'note' => $rule->note,
            'status' => $rule->status(),
            'is_active' => (bool) $rule->is_active,
            'block_logins' => (bool) $rule->block_logins,
            'can_block_logins' => in_array($rule->type, RegistrationBlockService::LOGIN_TYPES, true),
            'expires_at' => $rule->expires_at?->toJSON(),
            'hits' => (int) $rule->hits,
            'hits_week' => (int) ($week[$rule->id] ?? 0),
            'last_hit_at' => $rule->last_hit_at?->toJSON(),
            'created_by' => $rule->created_by ? ($creators[$rule->created_by] ?? null) : null,
            'created_at' => $rule->created_at?->toJSON(),
        ])->values()->all();
    }

    protected function weekHits(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        try {
            return DB::table('registration_block_daily')
                ->whereIn('registration_block_id', $ids)
                ->where('day', '>=', now()->subDays(6)->toDateString())
                ->where('is_login', false)
                ->selectRaw('registration_block_id, sum(hits) as total')
                ->groupBy('registration_block_id')
                ->pluck('total', 'registration_block_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    protected function summary(User $actor): array
    {
        $summary = Cache::remember(self::SUMMARY_KEY, 60, function () {
            $since = now()->subDays(6)->toDateString();
            $daily = [];
            $networks = [];

            try {
                $daily = DB::table('registration_block_daily')
                    ->where('day', '>=', $since)
                    ->where('is_login', false)
                    ->selectRaw('day, sum(hits) as total')
                    ->groupBy('day')
                    ->pluck('total', 'day')
                    ->mapWithKeys(fn ($v, $k) => [substr((string) $k, 0, 10) => (int) $v])
                    ->all();

                $stoppedByAsn = DB::table('registration_block_daily')
                    ->where('day', '>=', $since)
                    ->where('is_login', false)
                    ->where('asn', '>', 0)
                    ->selectRaw('asn, sum(hits) as total')
                    ->groupBy('asn')
                    ->pluck('total', 'asn')
                    ->map(fn ($v) => (int) $v)
                    ->all();
            } catch (Throwable) {
                $stoppedByAsn = [];
            }

            $allowedByAsn = DB::table('users')
                ->whereNotNull('signup_asn')
                ->where('created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('signup_asn, count(*) as total')
                ->groupBy('signup_asn')
                ->pluck('total', 'signup_asn')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($stoppedByAsn + $allowedByAsn as $asn => $unused) {
                $networks[] = [
                    'asn' => (int) $asn,
                    'allowed' => (int) ($allowedByAsn[$asn] ?? 0),
                    'stopped' => (int) ($stoppedByAsn[$asn] ?? 0),
                ];
            }

            usort($networks, fn ($a, $b) => ($b['allowed'] + $b['stopped']) <=> ($a['allowed'] + $a['stopped']));
            $networks = array_slice($networks, 0, 6);
            $labels = IpDataService::asnLabels(array_column($networks, 'asn'));

            $series = [];
            for ($i = 6; $i >= 0; $i--) {
                $day = now()->subDays($i)->toDateString();
                $series[] = ['date' => $day, 'count' => (int) ($daily[$day] ?? 0)];
            }

            return [
                'stopped_week' => array_sum(array_column($series, 'count')),
                'series' => $series,
                'active_rules' => RegistrationBlock::query()->enforced()->count(),
                'networks' => array_map(fn ($n) => $n + ['label' => $labels[$n['asn']] ?? null], $networks),
                'ip_data' => $this->ipData(),
            ];
        });

        if (StaffService::can($actor, 'onboarding')) {
            $summary['waiting'] = AdminOverviewService::counts(['onboarding'])['onboarding'] ?? 0;
        }

        $summary['types'] = RegistrationBlockService::TYPES;
        $summary['login_types'] = RegistrationBlockService::LOGIN_TYPES;
        $summary['exact_types'] = RegistrationBlockService::EXACT_TYPES;
        $summary['formats'] = RegistrationBlockExchangeService::FORMATS;

        return $summary;
    }

    protected function ipData(): array
    {
        $datasets = IpDataService::datasets();
        $updated = collect($datasets)
            ->pluck('active')
            ->filter()
            ->map(fn (IpDataset $d) => $d->activated_at ?? $d->finished_at)
            ->filter()
            ->sortBy(fn ($date) => $date->getTimestamp())
            ->first();

        return [
            'available' => IpDataService::available(),
            'updated_at' => $updated?->toJSON(),
            'running' => collect($datasets)->contains(fn ($d) => $d['running'] !== null),
        ];
    }

    protected function forget(): void
    {
        Cache::forget(self::SUMMARY_KEY);
        AdminOverviewService::forgetSections();
    }
}
