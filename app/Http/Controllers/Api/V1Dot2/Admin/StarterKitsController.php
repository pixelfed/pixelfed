<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\StarterKitReport;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\RemoteStarterKitService;
use App\Services\StarterKitModerationService;
use App\Services\StarterKitPickService;
use App\Services\StarterKitReportService;
use App\Services\StarterKitService;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StarterKitsController extends AdminApiController
{
    public const array FILTERS = ['all', 'remote', 'picked', 'sensitive', 'hidden', 'reported'];

    public const array ACTIONS = ['hide', 'show', 'sensitive', 'unsensitive', 'remove', 'pick', 'unpick', 'block_server'];

    public const array REMOTE_ACTIONS = ['hide', 'show', 'sensitive', 'unsensitive', 'block_server'];

    private const int PER_PAGE = 25;

    private const string STATS_KEY = 'pf:admin:starter-kits:stats:v2';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'kits');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = trim(ltrim((string) ($data['q'] ?? ''), '@'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $kits = StarterKit::query()
            ->when($filter === 'all', fn (Builder $w) => $w->whereNull('uri'))
            ->when($filter === 'remote', fn (Builder $w) => $w->whereNotNull('uri'))
            ->when($filter === 'picked', fn (Builder $w) => $w->whereIn('id', StarterKitPickService::ids() ?: [0]))
            ->when($filter === 'sensitive', fn (Builder $w) => $w->where('sensitive', true))
            ->when($filter === 'hidden', fn (Builder $w) => $w->whereNotNull('hidden_at'))
            ->when($filter === 'reported', fn (Builder $w) => $w->whereIn('id', StarterKitReport::query()->select('starter_kit_id')->where('open', true)))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $m) => $m
                ->where('name', 'like', $like)
                ->orWhere('domain', 'like', $like)
                ->orWhereIn('profile_id', Profile::query()->select('id')->where('username', 'like', $like))))
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $kits->count() > self::PER_PAGE;
        $kits = $kits->take(self::PER_PAGE);
        $counts = $this->counts($kits->pluck('id')->all());
        $users = $this->users($kits->pluck('profile_id')->unique()->all());

        return $this->json([
            'data' => $kits->map(fn (StarterKit $kit) => $this->present($kit, $counts[$kit->id] ?? [], $users))->values()->all(),
            'picks' => $this->picks(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'settings' => $this->settings(),
        ]);
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
        ]);

        $kit = StarterKit::query()->with('profile')->findOrFail((int) $id);
        $action = $data['action'];
        $meta = ['name' => $kit->name, 'owner' => $kit->profile?->username];

        abort_if($kit->isRemote() && ! in_array($action, self::REMOTE_ACTIONS, true), 422, 'This can\'t be done to a kit from another server.');
        abort_if(! $kit->isRemote() && $action === 'block_server', 422, 'This kit was made on this server.');

        if ($action === 'block_server') {
            $meta['domain'] = $kit->domain;
        }

        if ($action === 'pick') {
            $blocked = StarterKitPickService::blocked($kit);
            abort_if($blocked !== null, 422, (string) $blocked);
            abort_if(! StarterKitPickService::picked($kit->id) && count(StarterKitPickService::ids()) >= StarterKitPickService::MAX, 422, 'You can show up to '.StarterKitPickService::MAX.' kits to new people.');
        }

        match ($action) {
            'pick' => StarterKitPickService::add($kit),
            'unpick' => StarterKitPickService::drop($kit->id),
            'hide' => StarterKitModerationService::hide($kit),
            'show' => StarterKitModerationService::unhide($kit),
            'sensitive' => StarterKitModerationService::markSensitive($kit),
            'unsensitive' => StarterKitModerationService::unmarkSensitive($kit),
            'remove' => StarterKitModerationService::remove($kit),
            'block_server' => RemoteStarterKitService::blockDomain((string) $kit->domain),
            default => null,
        };

        Cache::forget(self::STATS_KEY);
        $this->audit($actor, 'kit.'.$action, 'starter_kit', (int) $kit->id, $meta);

        if ($action === 'remove') {
            return $this->json(['id' => (string) $kit->id, 'removed' => true]);
        }

        $kit->refresh();

        return $this->json($this->present($kit, $this->counts([$kit->id])[$kit->id] ?? [], $this->users([(int) $kit->profile_id])));
    }

    public function reports(Request $request, $id): JsonResponse
    {
        $this->staff($request, 'kits');

        $kit = StarterKit::query()->with('profile')->findOrFail((int) $id);
        $reporters = StarterKitReport::query()->where('starter_kit_id', $kit->id)->where('open', true)->pluck('profile_id')->unique()->all();

        return $this->json([
            'kit' => $this->present($kit, $this->counts([$kit->id])[$kit->id] ?? [], $this->users([(int) $kit->profile_id])),
            ...StarterKitReportService::details($kit, $this->users($reporters)),
        ]);
    }

    public function closeReports(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);

        $kit = StarterKit::query()->with('profile')->findOrFail((int) $id);
        $closed = StarterKitReportService::close($kit, 'dismissed', (int) $actor->profile_id);

        Cache::forget(self::STATS_KEY);
        $this->audit($actor, 'kit.reports.close', 'starter_kit', (int) $kit->id, ['name' => $kit->name, 'closed' => $closed]);

        return $this->json($this->present($kit, $this->counts([$kit->id])[$kit->id] ?? [], $this->users([(int) $kit->profile_id])));
    }

    public function updatePicks(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);

        $data = $request->validate([
            'ids' => 'present|array|max:'.StarterKitPickService::MAX,
            'ids.*' => 'required|numeric',
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $kits = StarterKit::query()->with('profile')->whereIn('id', $ids)->get()->keyBy('id');
        $before = StarterKitPickService::ids();

        foreach ($ids as $kitId) {
            $kit = $kits->get($kitId);
            abort_unless($kit instanceof StarterKit, 422, 'One of these kits no longer exists.');

            if (! in_array($kitId, $before, true)) {
                $blocked = StarterKitPickService::blocked($kit);
                abort_if($blocked !== null, 422, $kit->name.': '.$blocked);
            }
        }

        StarterKitPickService::store($ids);

        foreach (array_diff($ids, $before) as $added) {
            StarterKitModerationService::notify($kits->get($added), StarterKitModerationService::PICKED);
        }

        $this->audit($actor, 'kit.picks', null, null, ['from' => $before, 'to' => $ids]);

        return $this->json(['picks' => $this->picks()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'remote' => 'sometimes|boolean',
            'create_mode' => ['required', Rule::in(StarterKitService::CREATE_MODES)],
            'max_per_account' => 'required|integer|min:1|max:100',
            'max_items' => 'required|integer|min:1|max:'.StarterKitService::ITEMS_CEILING,
        ]);

        $before = $this->settings();

        ConfigCacheService::put('pixelfed.starter_kits.enabled', (bool) $data['enabled']);
        ConfigCacheService::put('pixelfed.starter_kits.create_mode', (string) $data['create_mode']);
        ConfigCacheService::put('pixelfed.starter_kits.max_per_account', (int) $data['max_per_account']);
        ConfigCacheService::put('pixelfed.starter_kits.max_items', (int) $data['max_items']);

        if (array_key_exists('remote', $data)) {
            RemoteStarterKitService::setSwitch((bool) $data['remote']);
        }

        Cache::forget(Config::CACHE_KEY);

        $after = $this->settings();
        $this->audit($actor, 'settings.kits', null, null, ['from' => $before, 'to' => $after]);

        return $this->json($after);
    }

    public function unblockServer(Request $request, string $domain): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);
        $domain = strtolower(trim($domain));

        abort_unless(in_array($domain, RemoteStarterKitService::blockedDomains(), true), 404, 'That server is not blocked.');

        RemoteStarterKitService::unblockDomain($domain);
        Cache::forget(Config::CACHE_KEY);
        $this->audit($actor, 'kit.unblock_server', null, null, ['domain' => $domain]);

        return $this->json($this->settings());
    }

    /**
     * @param  array<int, int|string>  $profileIds
     * @return array<int, int>
     */
    protected function users(array $profileIds): array
    {
        return $profileIds
            ? User::query()->whereIn('profile_id', $profileIds)->pluck('id', 'profile_id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, array{people?: int, declined?: int, reports?: int}>
     */
    protected function counts(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $out = [];

        foreach (StarterKitReportService::openCounts($ids) as $kitId => $total) {
            $out[$kitId]['reports'] = $total;
        }

        StarterKitItem::query()
            ->whereIn('starter_kit_id', $ids)
            ->whereIn('state', [StarterKitItem::STATE_ACCEPTED, StarterKitItem::STATE_REJECTED])
            ->selectRaw('starter_kit_id, state, count(*) as total')
            ->groupBy('starter_kit_id', 'state')
            ->get()
            ->each(function ($row) use (&$out) {
                $key = (int) $row->state === StarterKitItem::STATE_ACCEPTED ? 'people' : 'declined';
                $out[(int) $row->starter_kit_id][$key] = (int) $row->total;
            });

        return $out;
    }

    /**
     * @param  array{people?: int, declined?: int, reports?: int}  $counts
     * @param  array<int, int>  $users
     * @return array<string, mixed>
     */
    protected function present(StarterKit $kit, array $counts, array $users): array
    {
        $owner = AccountService::get($kit->profile_id, true);

        return [
            'id' => (string) $kit->id,
            'name' => (string) $kit->name,
            'url' => $kit->url(),
            'owner' => $owner ? [
                'id' => (string) $owner['id'],
                'acct' => $owner['acct'] ?? $owner['username'] ?? null,
                'avatar' => $owner['avatar'] ?? null,
                'user_id' => isset($users[$kit->profile_id]) ? (string) $users[$kit->profile_id] : null,
            ] : null,
            'language' => $kit->language,
            'topic' => $kit->topic,
            'people' => $counts['people'] ?? 0,
            'declined' => $counts['declined'] ?? 0,
            'follows' => (int) $kit->follows_count,
            'reports' => $counts['reports'] ?? 0,
            'picked' => StarterKitPickService::picked($kit->id),
            'sensitive' => (bool) $kit->sensitive,
            'sensitive_by_staff' => (bool) $kit->staff_sensitive,
            'hidden' => $kit->hidden_at !== null,
            'hidden_at' => $kit->hidden_at?->toJSON(),
            'discoverable' => (bool) $kit->discoverable,
            'remote' => $kit->isRemote(),
            'domain' => $kit->isRemote() ? $kit->domain : null,
            'remote_url' => $kit->isRemote() ? ($kit->remote_url ?? $kit->uri) : null,
            'opens' => (int) $kit->opens_count,
            'server_blocked' => $kit->isRemote() && in_array(strtolower((string) $kit->domain), RemoteStarterKitService::blockedDomains(), true),
            'created_at' => $kit->created_at?->toJSON(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function picks(): array
    {
        $kits = StarterKitPickService::stored();
        $counts = $this->counts($kits->pluck('id')->all());

        return $kits->map(function (StarterKit $kit) use ($counts) {
            $owner = AccountService::get($kit->profile_id, true);

            return [
                'id' => (string) $kit->id,
                'name' => (string) $kit->name,
                'owner' => $owner['acct'] ?? $owner['username'] ?? null,
                'people' => $counts[$kit->id]['people'] ?? 0,
                'blocked' => StarterKitPickService::blocked($kit),
            ];
        })->values()->all();
    }

    /**
     * @return array{enabled: bool, remote: bool, blocked_servers: list<string>, create_mode: string, established_days: int, max_per_account: int, max_items: int, items_ceiling: int}
     */
    protected function settings(): array
    {
        return [
            'enabled' => StarterKitService::enabled(),
            'remote' => RemoteStarterKitService::switchedOn(),
            'blocked_servers' => RemoteStarterKitService::blockedDomains(),
            'create_mode' => StarterKitService::createMode(),
            'established_days' => StarterKitService::ESTABLISHED_DAYS,
            'max_per_account' => StarterKitService::maxPerAccount(),
            'max_items' => StarterKitService::maxItems(),
            'items_ceiling' => StarterKitService::ITEMS_CEILING,
        ];
    }

    /**
     * @return array<string, int>
     */
    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $since = now()->subDays(7);

            $local = StarterKit::query()->select('id')->whereNull('uri');

            return [
                'total' => StarterKit::query()->whereNull('uri')->count(),
                'week' => StarterKit::query()->whereNull('uri')->where('created_at', '>=', $since)->count(),
                'people' => StarterKitItem::query()->whereIn('starter_kit_id', $local)->where('state', StarterKitItem::STATE_ACCEPTED)->distinct()->count('profile_id'),
                'declined' => StarterKitItem::query()->whereIn('starter_kit_id', $local)->where('state', StarterKitItem::STATE_REJECTED)->distinct()->count('profile_id'),
                'follows' => (int) DB::table('starter_kit_follows')->count(),
                'follows_week' => (int) DB::table('starter_kit_follows')->where('created_at', '>=', $since)->count(),
                'hidden' => StarterKit::query()->whereNotNull('hidden_at')->count(),
                'reported' => StarterKitReport::query()->where('open', true)->distinct()->count('starter_kit_id'),
                'open_reports' => StarterKitReport::query()->where('open', true)->count(),
                'sensitive' => StarterKit::query()->where('sensitive', true)->count(),
                'remote' => StarterKit::query()->whereNotNull('uri')->count(),
            ];
        });
    }
}
