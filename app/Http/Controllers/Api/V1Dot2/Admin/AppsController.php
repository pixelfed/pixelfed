<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\OauthAppPipeline\OauthAppStats;
use App\Models\OauthApp;
use App\Models\User;
use App\Services\ConfigCacheService;
use App\Services\OauthAppService;
use App\Services\OauthAppUsageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class AppsController extends AdminApiController
{
    public const FILTERS = ['all', 'week', 'unused', 'pending', 'revoked'];

    private const PER_PAGE = 25;

    private const STATS_QUEUED_KEY = 'pf:admin:apps:stats-queued';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'apps');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $q = trim((string) ($data['q'] ?? ''));
        $page = (int) ($data['page'] ?? 1);
        $week = OauthAppUsageService::week();

        $query = OauthApp::query()->with('user:id,username')->withCount('clients');

        match ($filter) {
            'week' => $query->whereIn('id', array_keys($week['people']) ?: [0]),
            'unused' => $query->where('builtin', false)
                ->where('status', OauthApp::APPROVED)
                ->where('created_at', '<', now()->subDays(90))
                ->where(fn (Builder $inner) => $inner->whereNull('last_used_at')->orWhere('last_used_at', '<', now()->subDays(90))),
            'pending' => $query->where('status', OauthApp::PENDING),
            'revoked' => $query->where('status', OauthApp::REVOKED),
            default => null,
        };

        if ($q !== '') {
            $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(website) like ?', [$like]));
        }

        if ($filter === 'pending') {
            $query->orderByDesc('created_at');
        } else {
            $query->orderByRaw('status = ? desc', [OauthApp::PENDING])->orderByDesc('people')->orderByDesc('last_used_at');
        }

        $apps = $query->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $apps->count() > self::PER_PAGE;
        $apps = $apps->take(self::PER_PAGE);
        $last = OauthAppUsageService::lastUsed($apps->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->queueStats();

        return $this->json([
            'data' => $apps->map(fn (OauthApp $app) => $this->present($app, $week['people'][(int) $app->id] ?? 0, $last[(int) $app->id] ?? null))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats($week),
            'settings' => $this->settingsPayload(),
        ]);
    }

    public function act(Request $request, int $id, string $action): JsonResponse
    {
        $actor = $this->staff($request, 'apps', true);

        $app = OauthApp::query()->with('user:id,username')->withCount('clients')->findOrFail($id);

        abort_if($app->builtin, 422, 'Built in apps cannot be changed.');

        $allowed = match ($action) {
            'approve' => $app->status === OauthApp::PENDING,
            'revoke' => $app->status !== OauthApp::REVOKED,
            'restore' => $app->status === OauthApp::REVOKED,
            default => false,
        };

        abort_unless($allowed, 422, 'That does not apply to this app right now.');

        $before = $app->status;
        $people = (int) $app->people;

        match ($action) {
            'approve' => OauthAppService::approve($app, (int) $actor->id),
            'revoke' => OauthAppService::revoke($app, (int) $actor->id),
            'restore' => OauthAppService::restore($app, (int) $actor->id),
        };

        if ($action === 'revoke') {
            $app->forceFill(['people' => 0])->save();
        }

        $this->audit($actor, 'apps.'.$action, 'oauth_app', (int) $app->id, [
            'name' => $app->name,
            'website' => $app->website,
            'before' => $before,
            'people' => $people,
        ]);

        $app->refresh()->loadCount('clients')->load('user:id,username');

        return $this->json($this->present($app, 0, null));
    }

    public function settings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'apps', true);

        $data = $request->validate([
            'open' => 'required|boolean',
            'review' => 'required|boolean',
        ]);

        $before = $this->settingsPayload();

        ConfigCacheService::put(OauthAppService::OPEN_KEY, (bool) $data['open']);
        ConfigCacheService::put(OauthAppService::REVIEW_KEY, (bool) $data['review']);

        $after = $this->settingsPayload();

        $this->audit($actor, 'apps.settings', null, null, ['before' => $before, 'after' => $after]);

        return $this->json($after);
    }

    /**
     * @return array{open: bool, review: bool}
     */
    private function settingsPayload(): array
    {
        return [
            'open' => OauthAppService::open(),
            'review' => OauthAppService::review(),
        ];
    }

    /**
     * @param  array{people: array<int, int>, active: int}  $week
     * @return array<string, mixed>
     */
    private function stats(array $week): array
    {
        $counts = Cache::remember('pf:admin:apps:counts', 300, fn () => [
            'registered' => OauthApp::query()->where('builtin', false)->where('status', '!=', OauthApp::REVOKED)->count(),
            'new_week' => OauthApp::query()->where('builtin', false)->where('created_at', '>=', now()->subDays(7))->count(),
        ]);

        $total = array_sum($week['people']);
        $topIds = array_slice(array_keys($week['people']), 0, 5);
        $names = OauthApp::query()->whereIn('id', $topIds ?: [0])->pluck('name', 'id');
        $top = [];

        foreach ($topIds as $id) {
            if (! isset($names[$id])) {
                continue;
            }

            $top[] = [
                'id' => (string) $id,
                'name' => (string) $names[$id],
                'people' => $week['people'][$id],
                'share' => $total > 0 ? round($week['people'][$id] / $total * 100, 1) : 0,
            ];
        }

        $sessions = OauthAppUsageService::sessions();

        return [
            'registered' => (int) $counts['registered'],
            'new_week' => (int) $counts['new_week'],
            'sessions' => $sessions['sessions'] ?? null,
            'sessions_at' => $sessions['at'] ?? null,
            'active_week' => $week['active'],
            'pending' => OauthApp::query()->where('status', OauthApp::PENDING)->count(),
            'top' => $top,
        ];
    }

    private function queueStats(): void
    {
        if (OauthAppUsageService::sessions() === null && Cache::add(self::STATS_QUEUED_KEY, 1, 3600)) {
            OauthAppStats::dispatch()->onQueue('low');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(OauthApp $app, int $weekPeople, ?int $lastTimestamp): array
    {
        $last = $app->last_used_at;

        if ($lastTimestamp && (! $last || $lastTimestamp > $last->timestamp)) {
            $last = Carbon::createFromTimestamp($lastTimestamp);
        }

        $owner = $app->user instanceof User ? ['id' => (string) $app->user->id, 'username' => (string) $app->user->username] : null;

        return [
            'id' => (string) $app->id,
            'name' => $app->name,
            'website' => $app->website,
            'redirects' => $app->redirect ? array_map(fn (string $origin) => $this->origin($origin), explode(' ', $app->redirect)) : [],
            'status' => $app->builtin ? 'builtin' : $app->status,
            'scopes' => $app->scopes ? explode(' ', $app->scopes) : [],
            'people' => (int) $app->people,
            'week_people' => $weekPeople,
            'clients' => (int) ($app->clients_count ?? 0),
            'last_used_at' => $last?->toIso8601String(),
            'created_at' => $app->created_at?->toIso8601String(),
            'reviewed_at' => $app->reviewed_at?->toIso8601String(),
            'owner' => $owner,
        ];
    }

    private function origin(string $origin): string
    {
        if ($origin === 'oob') {
            return 'Copy and paste code';
        }

        return str_ends_with($origin, ':') ? $origin.'//' : $origin;
    }
}
