<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\InstancePipeline\FetchNodeinfoPipeline;
use App\Models\Instance;
use App\Models\ModeratedProfile;
use App\Models\Profile;
use App\Services\DeliveryHostService;
use App\Services\DeliveryMetricsService;
use App\Services\InstanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServersController extends AdminApiController
{
    public const FILTERS = ['all', 'healthy', 'paused', 'limited', 'blocked', 'allowed'];

    public const IMPORT_MAX = 5000;

    public const ALLOW_MAX = 500;

    private const PER_PAGE = 25;

    public const STATS_KEY = 'pf:admin:servers:stats:v1';

    private const FOLLOWS_KEY = 'pf:admin:servers:follows:';

    private const FOLLOWERS_KEY = 'pf:admin:servers:followers:';

    private const COUNT_TTL = 3600;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:253',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = strtolower(trim((string) ($data['q'] ?? '')));

        $query = $this->filtered(Instance::query(), $filter)
            ->when($q !== '', fn ($w) => $w->where('domain', 'like', '%'.addcslashes($q, '%_\\').'%'));

        $servers = $this->ordered($query, $filter)
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $servers->count() > self::PER_PAGE;
        $servers = $servers->take(self::PER_PAGE);
        $follows = $this->follows($servers->pluck('domain')->all());

        return $this->json([
            'data' => $servers->map(fn (Instance $instance) => $this->present($instance, $follows[strtolower($instance->domain)] ?? 0))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'backlog' => DeliveryMetricsService::backlog(),
            'breaker' => DeliveryHostService::settings(),
        ]);
    }

    public function show(Request $request, string $domain): JsonResponse
    {
        $this->staff($request, 'servers');

        return $this->json($this->detail($this->find($domain)));
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'domain' => 'required|string|max:253',
            'blocked' => 'required|boolean',
            'unlisted' => 'required|boolean',
            'sensitive' => 'required|boolean',
            'notes' => 'sometimes|nullable|string|max:500',
        ]);

        $domain = $this->normalizeDomain($data['domain']);

        abort_unless($domain, 422, 'Enter a domain like example.com.');
        abort_if($this->isLocal($domain), 422, 'This is your own server.');
        abort_unless($data['blocked'] || $data['unlisted'] || $data['sensitive'], 422, 'Pick at least one restriction.');

        $instance = Instance::query()->where('domain', $domain)->first();
        $created = ! $instance;

        if (! $instance) {
            $instance = new Instance;
            $instance->domain = $domain;
            $instance->manually_added = true;
        }

        $before = $this->flags($instance);
        $instance->banned = (bool) $data['blocked'];
        $instance->unlisted = (bool) $data['unlisted'];
        $instance->auto_cw = (bool) $data['sensitive'];

        if (filled($data['notes'] ?? null)) {
            $instance->notes = [trim((string) $data['notes'])];
        }

        $this->settle($instance);
        $instance->save();
        $this->changed($instance);

        $this->audit($actor, 'server.restrict', 'instance', (int) $instance->id, [
            'domain' => $instance->domain,
            'created' => $created,
            'before' => $before,
            'after' => $this->flags($instance),
        ]);

        return $this->json($this->detail($instance->fresh() ?? $instance), $created ? 201 : 200);
    }

    public function update(Request $request, string $domain): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'blocked' => 'sometimes|boolean',
            'unlisted' => 'sometimes|boolean',
            'sensitive' => 'sometimes|boolean',
            'allowed' => 'sometimes|boolean',
            'subdomains' => 'sometimes|boolean',
            'notes' => 'sometimes|nullable|string|max:500',
        ]);

        $instance = $this->find($domain);
        $before = $this->flags($instance);
        $access = $this->access($instance);
        $blocking = array_key_exists('blocked', $data) ? (bool) $data['blocked'] : (bool) $instance->banned;

        abort_if(($data['blocked'] ?? false) && $this->isLocal($instance->domain), 422, 'This is your own server.');
        abort_if(($data['allowed'] ?? false) && $this->isLocal($instance->domain), 422, 'Your own server is always allowed.');
        abort_if(($data['allowed'] ?? false) && $blocking, 422, 'Unblock this server before allowing it.');

        if (array_key_exists('blocked', $data)) {
            $instance->banned = (bool) $data['blocked'];
        }

        if (array_key_exists('unlisted', $data)) {
            $instance->unlisted = (bool) $data['unlisted'];
        }

        if (array_key_exists('sensitive', $data)) {
            $instance->auto_cw = (bool) $data['sensitive'];
        }

        if (array_key_exists('allowed', $data)) {
            $instance->allowlisted = (bool) $data['allowed'];
        }

        if (array_key_exists('subdomains', $data)) {
            $instance->allow_subdomains = (bool) $data['subdomains'];
        }

        if (array_key_exists('notes', $data)) {
            $notes = trim((string) ($data['notes'] ?? ''));
            $instance->notes = $notes !== '' ? [$notes] : null;
        }

        $this->settle($instance);
        $instance->save();
        $this->changed($instance);

        $after = $this->flags($instance);
        $accessAfter = $this->access($instance);

        if ($before !== $after) {
            $this->audit($actor, 'server.restrict', 'instance', (int) $instance->id, [
                'domain' => $instance->domain,
                'before' => $before,
                'after' => $after,
            ]);
        }

        if ($access !== $accessAfter) {
            $this->audit($actor, 'server.allow', 'instance', (int) $instance->id, [
                'domain' => $instance->domain,
                'before' => $access,
                'after' => $accessAfter,
            ]);
        }

        if ($before === $after && $access === $accessAfter) {
            $this->audit($actor, 'server.notes', 'instance', (int) $instance->id, [
                'domain' => $instance->domain,
                'before' => $before,
                'after' => $after,
            ]);
        }

        return $this->json($this->detail($instance));
    }

    public function allow(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'domains' => 'required|string|max:100000',
            'subdomains' => 'sometimes|boolean',
        ]);

        $subdomains = (bool) ($data['subdomains'] ?? false);
        $entries = [];
        $invalid = [];

        foreach (preg_split('/[\s,;]+/', $data['domains'], -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $wildcard = str_starts_with(strtolower(trim($raw)), '*.');
            $domain = $this->normalizeDomain($raw);

            if (! $domain) {
                $invalid[] = mb_substr($raw, 0, 120);

                continue;
            }

            $entries[$domain] = ($entries[$domain] ?? false) || $wildcard || $subdomains;
        }

        abort_if($entries === [] && $invalid === [], 422, 'Enter at least one domain.');
        abort_if(count($entries) > self::ALLOW_MAX, 422, 'Allow up to '.self::ALLOW_MAX.' servers at a time.');

        $result = ['allowed' => [], 'updated' => [], 'already' => [], 'blocked' => [], 'local' => [], 'invalid' => array_values(array_unique($invalid))];
        $existing = [];

        foreach (array_chunk(array_keys($entries), 500) as $chunk) {
            Instance::query()->whereIn('domain', $chunk)->get()->each(function (Instance $instance) use (&$existing) {
                $existing[strtolower($instance->domain)] = $instance;
            });
        }

        foreach ($entries as $domain => $wantsSubdomains) {
            if ($this->isLocal($domain)) {
                $result['local'][] = $domain;

                continue;
            }

            $instance = $existing[$domain] ?? null;

            if ($instance && $instance->banned) {
                $result['blocked'][] = $domain;

                continue;
            }

            if ($instance && $instance->allowlisted && ((bool) $instance->allow_subdomains || ! $wantsSubdomains)) {
                $result['already'][] = $domain;

                continue;
            }

            $bucket = $instance && $instance->allowlisted ? 'updated' : 'allowed';

            if (! $instance) {
                $instance = new Instance;
                $instance->domain = $domain;
                $instance->manually_added = true;
            }

            $instance->allowlisted = true;
            $instance->allow_subdomains = (bool) $instance->allow_subdomains || $wantsSubdomains;
            $instance->save();
            InstanceService::forgetDomain($domain);

            $result[$bucket][] = $domain;
        }

        InstanceService::refresh();
        Cache::forget(self::STATS_KEY);

        if ($result['allowed'] !== [] || $result['updated'] !== []) {
            $this->audit($actor, 'server.allow_many', null, null, [
                'allowed' => count($result['allowed']),
                'updated' => count($result['updated']),
                'domains' => array_slice([...$result['allowed'], ...$result['updated']], 0, 50),
            ]);
        }

        return $this->json($result);
    }

    public function retry(Request $request, string $domain): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $instance = $this->find($domain);
        DeliveryHostService::reset($instance->domain);
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'server.retry', 'instance', (int) $instance->id, ['domain' => $instance->domain]);

        return $this->json($this->detail($instance->fresh() ?? $instance));
    }

    public function retryPaused(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $count = DeliveryHostService::resetPaused();
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'server.retry_paused', null, null, ['servers' => $count]);

        return $this->json(['retried' => $count]);
    }

    public function refresh(Request $request, string $domain): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $instance = $this->find($domain);
        $instance->user_count = Profile::query()->where('domain', $instance->domain)->count();
        $instance->forceFill([
            'nodeinfo_last_fetched' => null,
            'nodeinfo_timeout' => 0,
            'nodeinfo_next_after' => null,
        ])->save();

        $key = strtolower($instance->domain);
        Cache::forget(self::FOLLOWS_KEY.$key);
        Cache::forget(self::FOLLOWERS_KEY.$key);
        InstanceService::forgetDomain($instance->domain);

        FetchNodeinfoPipeline::dispatch($instance)->onQueue('low');

        $this->audit($actor, 'server.refresh', 'instance', (int) $instance->id, ['domain' => $instance->domain]);

        return $this->json($this->detail($instance));
    }

    public function export(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');

        $json = [
            'version' => 1,
            'auto_cw' => Instance::query()->where('auto_cw', true)->orderBy('domain')->pluck('domain')->all(),
            'unlisted' => Instance::query()->where('unlisted', true)->orderBy('domain')->pluck('domain')->all(),
            'banned' => Instance::query()->where('banned', true)->orderBy('domain')->pluck('domain')->all(),
            'created_at' => now()->format('c'),
        ];
        $json['_sha256'] = hash('sha256', (string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $this->json($json);
    }

    public function importPreview(Request $request): JsonResponse
    {
        $this->staff($request, 'servers', true);

        $request->validate([
            'file' => 'required_without:text|file|max:4096',
            'text' => 'required_without:file|nullable|string|max:1000000',
        ]);

        $raw = $request->hasFile('file')
            ? (string) file_get_contents((string) $request->file('file')->getRealPath())
            : (string) $request->input('text');

        $parsed = $this->parseBlocklist($raw);

        abort_if($parsed['format'] === null, 422, 'This file is not a blocklist we can read. Use a Pixelfed export, a Mastodon CSV or one domain per line.');

        $entries = $parsed['entries'];
        $existing = [];

        foreach (array_chunk(array_keys($entries), 500) as $chunk) {
            Instance::query()
                ->whereIn('domain', $chunk)
                ->get(['domain', 'banned', 'unlisted', 'auto_cw'])
                ->each(function (Instance $instance) use (&$existing) {
                    $existing[strtolower($instance->domain)] = $this->flags($instance);
                });
        }

        $rows = [];
        $counts = ['new' => 0, 'changed' => 0, 'same' => 0];

        foreach ($entries as $domain => $entry) {
            $current = $existing[$domain] ?? null;

            if ($current === null) {
                $status = 'new';
            } else {
                $merged = [
                    'blocked' => $current['blocked'] || $entry['blocked'],
                    'unlisted' => $current['unlisted'] || $entry['unlisted'],
                    'sensitive' => $current['sensitive'] || $entry['sensitive'],
                ];
                $status = $merged === $current ? 'same' : 'changed';
            }

            $counts[$status]++;
            $rows[] = ['domain' => $domain] + $entry + ['status' => $status];
        }

        return $this->json([
            'format' => $parsed['format'],
            'total' => count($rows),
            'skipped' => $parsed['skipped'],
            'truncated' => $parsed['truncated'],
            'counts' => $counts,
            'entries' => $rows,
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'entries' => 'required|array|min:1|max:'.self::IMPORT_MAX,
            'entries.*.domain' => 'required|string|max:253',
            'entries.*.blocked' => 'required|boolean',
            'entries.*.unlisted' => 'required|boolean',
            'entries.*.sensitive' => 'required|boolean',
            'entries.*.note' => 'nullable|string|max:500',
        ]);

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($data['entries'] as $entry) {
            $domain = $this->normalizeDomain((string) $entry['domain']);

            if (! $domain || $this->isLocal($domain) || ! ($entry['blocked'] || $entry['unlisted'] || $entry['sensitive'])) {
                $skipped++;

                continue;
            }

            $instance = Instance::query()->where('domain', $domain)->first();

            if (! $instance) {
                $instance = new Instance;
                $instance->domain = $domain;
                $instance->manually_added = true;
            }

            $before = $instance->exists ? $this->flags($instance) : null;
            $instance->banned = (bool) $instance->banned || $entry['blocked'];
            $instance->unlisted = (bool) $instance->unlisted || $entry['unlisted'];
            $instance->auto_cw = (bool) $instance->auto_cw || $entry['sensitive'];

            if (filled($entry['note'] ?? null) && empty($instance->notes)) {
                $instance->notes = [trim((string) $entry['note'])];
            }

            $this->settle($instance);

            if ($before !== null && $before === $this->flags($instance) && ! $instance->isDirty('notes')) {
                $skipped++;

                continue;
            }

            if ($before === null) {
                $created++;
            } else {
                $updated++;
            }

            $instance->save();
            InstanceService::forgetDomain($domain);
        }

        InstanceService::refresh();
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'server.import', null, null, [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        return $this->json([
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    /**
     * @return array{format: string|null, entries: array<string, array{blocked: bool, unlisted: bool, sensitive: bool, note: string|null}>, skipped: int, truncated: bool}
     */
    public function parseBlocklist(string $raw): array
    {
        $raw = trim(preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? '');
        $result = ['format' => null, 'entries' => [], 'skipped' => 0, 'truncated' => false];

        if ($raw === '') {
            return $result;
        }

        $rows = [];

        if (str_starts_with($raw, '{') || str_starts_with($raw, '[')) {
            $json = json_decode($raw, true);

            if (! is_array($json)) {
                return $result;
            }

            if (array_is_list($json)) {
                $result['format'] = 'mastodon';
                foreach ($json as $item) {
                    if (is_array($item)) {
                        $rows[] = $this->mastodonRow($item);
                    } else {
                        $result['skipped']++;
                    }
                }
            } elseif (isset($json['banned']) || isset($json['unlisted']) || isset($json['auto_cw'])) {
                $result['format'] = 'pixelfed';
                foreach (['banned' => 'blocked', 'unlisted' => 'unlisted', 'auto_cw' => 'sensitive'] as $key => $flag) {
                    foreach ((array) ($json[$key] ?? []) as $domain) {
                        $rows[] = ['domain' => $domain, 'blocked' => $flag === 'blocked', 'unlisted' => $flag === 'unlisted', 'sensitive' => $flag === 'sensitive', 'note' => null];
                    }
                }
            } else {
                return $result;
            }
        } else {
            $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
            $first = strtolower(ltrim((string) ($lines[0] ?? '')));

            if (str_starts_with($first, '#domain') || str_starts_with($first, 'domain,')) {
                $result['format'] = 'mastodon';
                $header = array_map(fn ($h) => strtolower(trim(ltrim((string) $h, '#'))), str_getcsv((string) array_shift($lines), ',', '"', ''));

                foreach ($lines as $line) {
                    if (trim($line) === '') {
                        continue;
                    }
                    $cells = str_getcsv($line, ',', '"', '');
                    $item = [];
                    foreach ($header as $i => $name) {
                        $item[$name] = $cells[$i] ?? null;
                    }
                    $rows[] = $this->mastodonRow($item);
                }
            } else {
                $result['format'] = 'list';
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '//')) {
                        continue;
                    }
                    $rows[] = ['domain' => strtok($line, " \t,") ?: '', 'blocked' => true, 'unlisted' => false, 'sensitive' => false, 'note' => null];
                }
            }
        }

        foreach ($rows as $row) {
            if ($row === null) {
                $result['skipped']++;

                continue;
            }

            $domain = is_string($row['domain']) ? $this->normalizeDomain($row['domain']) : null;

            if (! $domain || $this->isLocal($domain) || ! ($row['blocked'] || $row['unlisted'] || $row['sensitive'])) {
                $result['skipped']++;

                continue;
            }

            if (! isset($result['entries'][$domain]) && count($result['entries']) >= self::IMPORT_MAX) {
                $result['truncated'] = true;

                continue;
            }

            $current = $result['entries'][$domain] ?? ['blocked' => false, 'unlisted' => false, 'sensitive' => false, 'note' => null];
            $result['entries'][$domain] = [
                'blocked' => $current['blocked'] || $row['blocked'],
                'unlisted' => $current['unlisted'] || $row['unlisted'],
                'sensitive' => $current['sensitive'] || $row['sensitive'],
                'note' => $current['note'] ?? (filled($row['note']) ? mb_substr(trim((string) $row['note']), 0, 500) : null),
            ];
        }

        return $result;
    }

    public function normalizeDomain(string $value): ?string
    {
        $value = strtolower(trim($value));

        if (str_contains($value, '://')) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        }

        $value = rtrim(explode('/', $value)[0], '.');

        if (str_starts_with($value, '*.')) {
            $value = substr($value, 2);
        }

        if ($value === '' || ! str_contains($value, '.') || str_contains($value, '*') || strlen($value) > 253) {
            return null;
        }

        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $value)) {
            $ascii = idn_to_ascii($value, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (! is_string($ascii)) {
                return null;
            }
            $value = $ascii;
        }

        return filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{domain: mixed, blocked: bool, unlisted: bool, sensitive: bool, note: string|null}|null
     */
    private function mastodonRow(array $item): ?array
    {
        $severity = strtolower(trim((string) ($item['severity'] ?? 'suspend')));

        if (! in_array($severity, ['suspend', 'silence'], true)) {
            return null;
        }

        $note = $item['public_comment'] ?? $item['comment'] ?? null;

        return [
            'domain' => $item['domain'] ?? null,
            'blocked' => $severity === 'suspend',
            'unlisted' => $severity === 'silence',
            'sensitive' => false,
            'note' => is_string($note) && trim($note) !== '' ? $note : null,
        ];
    }

    private function find(string $domain): Instance
    {
        return Instance::query()->where('domain', strtolower($domain))->firstOrFail();
    }

    private function isLocal(string $domain): bool
    {
        return strtolower($domain) === strtolower((string) config('pixelfed.domain.app'));
    }

    /**
     * @return array{blocked: bool, unlisted: bool, sensitive: bool}
     */
    private function flags(Instance $instance): array
    {
        return [
            'blocked' => (bool) $instance->banned,
            'unlisted' => (bool) $instance->unlisted,
            'sensitive' => (bool) $instance->auto_cw,
        ];
    }

    private function access(Instance $instance): array
    {
        return [
            'allowed' => (bool) $instance->allowlisted,
            'subdomains' => (bool) $instance->allow_subdomains,
        ];
    }

    private function settle(Instance $instance): void
    {
        if ($instance->banned || ! $instance->allowlisted) {
            $instance->allowlisted = false;
            $instance->allow_subdomains = false;
        }
    }

    private function changed(Instance $instance): void
    {
        InstanceService::refresh();
        InstanceService::forgetDomain($instance->domain);
        Cache::forget(self::STATS_KEY);
    }

    /**
     * @param  Builder<Instance>  $query
     * @return Builder<Instance>
     */
    private function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'blocked' => $query->where('banned', true),
            'allowed' => $query->where('allowlisted', true)->where('banned', false),
            'limited' => $query->where('banned', false)->where(fn ($w) => $w->where('unlisted', true)->orWhere('auto_cw', true)),
            'paused' => $this->unrestricted($query)->where(fn ($w) => $w->where('delivery_timeout', true)->orWhereNotNull('delivery_failed_at')),
            'healthy' => $this->unrestricted($query)->where('delivery_timeout', false)->whereNull('delivery_failed_at'),
            default => $query,
        };
    }

    /**
     * @param  Builder<Instance>  $query
     * @return Builder<Instance>
     */
    private function unrestricted(Builder $query): Builder
    {
        return $query->where('banned', false)->where('unlisted', false)->where('auto_cw', false);
    }

    /**
     * @param  Builder<Instance>  $query
     * @return Builder<Instance>
     */
    private function ordered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'paused' => $query->orderByRaw('delivery_next_after is null')->orderBy('delivery_next_after')->orderByDesc('id'),
            'blocked', 'limited' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            'allowed' => $query->orderBy('domain'),
            default => $query->orderByRaw('user_count is null')->orderByDesc('user_count')->orderByDesc('id'),
        };
    }

    private function state(Instance $instance): string
    {
        if ($instance->banned) {
            return 'blocked';
        }

        if ($instance->unlisted || $instance->auto_cw) {
            return 'limited';
        }

        return match (DeliveryHostService::state($instance)) {
            DeliveryHostService::STATE_FAILED => 'stopped',
            DeliveryHostService::STATE_OPEN => 'paused',
            DeliveryHostService::STATE_HALF_OPEN => 'retrying',
            DeliveryHostService::STATE_FAILING => 'failing',
            default => 'healthy',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Instance $instance, int $follows): array
    {
        $delivery = DeliveryHostService::state($instance);

        return [
            'id' => (string) $instance->id,
            'domain' => $instance->domain,
            'software' => $instance->software ?: null,
            'known' => (int) $instance->user_count,
            'follows' => $follows,
            'last_seen_at' => $instance->last_seen_at?->toIso8601String(),
            'blocked' => (bool) $instance->banned,
            'unlisted' => (bool) $instance->unlisted,
            'sensitive' => (bool) $instance->auto_cw,
            'allowed' => (bool) $instance->allowlisted && ! $instance->banned,
            'allow_subdomains' => (bool) $instance->allow_subdomains && ! $instance->banned,
            'state' => $this->state($instance),
            'delivery' => [
                'state' => $delivery,
                'failures' => (int) $instance->delivery_failures,
                'down_since' => $instance->delivery_down_since?->toIso8601String(),
                'next_attempt_at' => $delivery === DeliveryHostService::STATE_OPEN ? $instance->delivery_next_after?->toIso8601String() : null,
                'failed_at' => $instance->delivery_failed_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Instance $instance): array
    {
        $domain = strtolower($instance->domain);
        $notes = array_values(array_filter((array) ($instance->notes ?? []), fn ($note) => is_string($note) && trim($note) !== ''));

        return $this->present($instance, $this->follows([$domain])[$domain] ?? 0) + [
            'name' => $instance->name ?: null,
            'url' => 'https://'.$domain,
            'notes' => implode("\n\n", $notes),
            'first_seen_at' => $instance->created_at?->toIso8601String(),
            'nodeinfo_at' => $instance->nodeinfo_last_fetched?->toIso8601String(),
            'manually_added' => (bool) $instance->manually_added,
            'followers' => $this->followers($domain),
            'moderated' => ModeratedProfile::query()->where('domain', $domain)->count(),
            'breaker' => DeliveryHostService::settings(),
            'last_error' => DeliveryHostService::lastErrors([$domain])[$domain]['error'] ?? null,
        ];
    }

    /**
     * @param  array<int, string>  $domains
     * @return array<string, int>
     */
    private function follows(array $domains): array
    {
        $out = [];
        $missing = [];

        foreach ($domains as $domain) {
            $domain = strtolower($domain);
            $cached = Cache::get(self::FOLLOWS_KEY.$domain);
            if ($cached === null) {
                $missing[] = $domain;
            } else {
                $out[$domain] = (int) $cached;
            }
        }

        if ($missing === []) {
            return $out;
        }

        $counts = DB::table('followers')
            ->join('profiles', 'profiles.id', '=', 'followers.following_id')
            ->whereIn('profiles.domain', $missing)
            ->where('followers.local_profile', true)
            ->groupBy('profiles.domain')
            ->selectRaw('profiles.domain as domain, count(*) as total')
            ->pluck('total', 'domain');

        foreach ($missing as $domain) {
            $out[$domain] = (int) ($counts[$domain] ?? 0);
            Cache::put(self::FOLLOWS_KEY.$domain, $out[$domain], self::COUNT_TTL);
        }

        return $out;
    }

    private function followers(string $domain): int
    {
        return (int) Cache::remember(self::FOLLOWERS_KEY.$domain, self::COUNT_TTL, function () use ($domain) {
            return DB::table('followers')
                ->join('profiles', 'profiles.id', '=', 'followers.profile_id')
                ->where('profiles.domain', $domain)
                ->where('followers.local_following', true)
                ->count();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $withSoftware = Instance::query()->whereNotNull('software')->where('software', '!=', '');
            $total = (clone $withSoftware)->count();
            $top = (clone $withSoftware)
                ->selectRaw('lower(software) as sw, count(*) as total')
                ->groupByRaw('lower(software)')
                ->orderByDesc('total')
                ->limit(4)
                ->get()
                // @phpstan-ignore-next-line
                ->map(fn ($row) => ['name' => (string) $row->sw, 'count' => (int) $row->total])
                ->all();

            return [
                'known' => Instance::query()->count(),
                'week' => Instance::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'active' => Instance::query()->where('last_seen_at', '>=', now()->subDays(30))->count(),
                'healthy' => $this->filtered(Instance::query(), 'healthy')->count(),
                'paused' => $this->filtered(Instance::query(), 'paused')->count(),
                'limited' => $this->filtered(Instance::query(), 'limited')->count(),
                'blocked' => $this->filtered(Instance::query(), 'blocked')->count(),
                'allowed' => $this->filtered(Instance::query(), 'allowed')->count(),
                'software' => $top,
                'software_total' => $total,
            ];
        });
    }
}
