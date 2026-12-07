<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\StarterKitModerationService;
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
    public const array FILTERS = ['all', 'sensitive', 'hidden'];

    public const array ACTIONS = ['hide', 'show', 'sensitive', 'unsensitive', 'remove'];

    private const int PER_PAGE = 25;

    private const string STATS_KEY = 'pf:admin:starter-kits:stats:v1';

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
            ->when($filter === 'sensitive', fn (Builder $w) => $w->where('sensitive', true))
            ->when($filter === 'hidden', fn (Builder $w) => $w->whereNotNull('hidden_at'))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $m) => $m
                ->where('name', 'like', $like)
                ->orWhereIn('profile_id', Profile::query()->select('id')->whereNull('domain')->where('username', 'like', $like))))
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

        match ($action) {
            'hide' => StarterKitModerationService::hide($kit),
            'show' => StarterKitModerationService::unhide($kit),
            'sensitive' => StarterKitModerationService::markSensitive($kit),
            'unsensitive' => StarterKitModerationService::unmarkSensitive($kit),
            'remove' => StarterKitModerationService::remove($kit),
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

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'kits', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'create_mode' => ['required', Rule::in(StarterKitService::CREATE_MODES)],
            'max_per_account' => 'required|integer|min:1|max:100',
            'max_items' => 'required|integer|min:1|max:'.StarterKitService::ITEMS_CEILING,
        ]);

        $before = $this->settings();

        ConfigCacheService::put('pixelfed.starter_kits.enabled', (bool) $data['enabled']);
        ConfigCacheService::put('pixelfed.starter_kits.create_mode', (string) $data['create_mode']);
        ConfigCacheService::put('pixelfed.starter_kits.max_per_account', (int) $data['max_per_account']);
        ConfigCacheService::put('pixelfed.starter_kits.max_items', (int) $data['max_items']);

        Cache::forget(Config::CACHE_KEY);

        $after = $this->settings();
        $this->audit($actor, 'settings.kits', null, null, ['from' => $before, 'to' => $after]);

        return $this->json($after);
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
     * @return array<int, array{people: int, declined: int}>
     */
    protected function counts(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $out = [];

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
     * @param  array{people?: int, declined?: int}  $counts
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
            'sensitive' => (bool) $kit->sensitive,
            'sensitive_by_staff' => (bool) $kit->staff_sensitive,
            'hidden' => $kit->hidden_at !== null,
            'hidden_at' => $kit->hidden_at?->toJSON(),
            'discoverable' => (bool) $kit->discoverable,
            'created_at' => $kit->created_at?->toJSON(),
        ];
    }

    /**
     * @return array{enabled: bool, create_mode: string, established_days: int, max_per_account: int, max_items: int, items_ceiling: int}
     */
    protected function settings(): array
    {
        return [
            'enabled' => StarterKitService::enabled(),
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

            return [
                'total' => StarterKit::query()->count(),
                'week' => StarterKit::query()->where('created_at', '>=', $since)->count(),
                'people' => StarterKitItem::query()->where('state', StarterKitItem::STATE_ACCEPTED)->distinct()->count('profile_id'),
                'declined' => StarterKitItem::query()->where('state', StarterKitItem::STATE_REJECTED)->distinct()->count('profile_id'),
                'follows' => (int) DB::table('starter_kit_follows')->count(),
                'follows_week' => (int) DB::table('starter_kit_follows')->where('created_at', '>=', $since)->count(),
                'hidden' => StarterKit::query()->whereNotNull('hidden_at')->count(),
                'sensitive' => StarterKit::query()->where('sensitive', true)->count(),
            ];
        });
    }
}
