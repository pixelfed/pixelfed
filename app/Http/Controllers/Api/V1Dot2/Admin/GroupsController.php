<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\GroupService;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class GroupsController extends AdminApiController
{
    public const FILTERS = ['all', 'public', 'local', 'private', 'flagged', 'reported'];

    public const ACTIONS = ['hide', 'show', 'suspend', 'unsuspend'];

    private const PER_PAGE = 25;

    private const STATS_KEY = 'pf:admin:groups:stats:v1';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'groups');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = trim((string) ($data['q'] ?? ''));

        $groups = $this->filtered(Group::query(), $filter)
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->withCount(['members as approved_count' => fn ($m) => $m->where('join_request', false)])
            ->orderByDesc('approved_count')
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $groups->count() > self::PER_PAGE;
        $groups = $groups->take(self::PER_PAGE);
        $ids = $groups->pluck('id')->all();
        $week = $this->week($ids);
        $reports = $this->openReports($ids);
        $users = $this->users($groups->pluck('profile_id')->filter()->unique()->all());

        return $this->json([
            'data' => $groups->map(fn (Group $group) => $this->present($group, $week[$group->id] ?? 0, $reports[$group->id] ?? 0, $users))->values()->all(),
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
        $actor = $this->staff($request, 'groups', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
        ]);

        $group = Group::query()->findOrFail((int) $id);
        $action = $data['action'];

        match ($action) {
            'hide' => $group->discoverable = false,
            'show' => $group->discoverable = true,
            'suspend' => $group->status = 'suspended',
            'unsuspend' => $group->status = null,
        };

        $group->save();
        GroupService::del($group->id);
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'group.'.$action, 'group', (int) $group->id, ['name' => $group->name]);

        $group->loadCount(['members as approved_count' => fn ($m) => $m->where('join_request', false)]);

        return $this->json($this->present(
            $group,
            $this->week([$group->id])[$group->id] ?? 0,
            $this->openReports([$group->id])[$group->id] ?? 0,
            $this->users($group->profile_id ? [(int) $group->profile_id] : [])
        ));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'groups', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'federation' => 'required|boolean',
            'create_mode' => ['required', Rule::in(GroupService::CREATE_MODES)],
            'create_max' => 'required|integer|min:1|max:1000',
            'member_max' => 'required|integer|min:0|max:1000000',
        ]);

        $before = $this->settings();
        $mode = $data['create_mode'];

        ConfigCacheService::put('groups.enabled', (bool) $data['enabled']);
        ConfigCacheService::put('groups.federation', (bool) $data['federation']);
        ConfigCacheService::put('groups.acl.create_group.users', in_array($mode, ['everyone', 'established'], true));
        ConfigCacheService::put('groups.acl.create_group.admins', $mode !== 'nobody');
        ConfigCacheService::put('groups.acl.create_group.min_account_days', $mode === 'established' ? GroupService::ESTABLISHED_DAYS : 0);
        ConfigCacheService::put('groups.limits.create_max', (int) $data['create_max']);
        ConfigCacheService::put('groups.limits.member_max', (int) $data['member_max']);

        Cache::forget(Config::CACHE_KEY);

        $after = $this->settings();
        $this->audit($actor, 'settings.groups', null, null, ['from' => $before, 'to' => $after]);

        return $this->json($after);
    }

    /**
     * @param  Builder<Group>  $query
     * @return Builder<Group>
     */
    protected function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'public' => $query->where('is_private', false)->where('local_only', false),
            'local' => $query->where('local_only', true),
            'private' => $query->where('is_private', true),
            'flagged' => $query->where(fn ($w) => $w->whereNotNull('status')->orWhere('discoverable', false)),
            'reported' => $query->whereIn('id', GroupReport::query()->where('open', true)->select('group_id')),
            default => $query,
        };
    }

    /**
     * @param  int[]  $profileIds
     * @return array<int, int>
     */
    protected function users(array $profileIds): array
    {
        return $profileIds
            ? User::query()->whereIn('profile_id', $profileIds)->pluck('id', 'profile_id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    protected function present(Group $group, int $week, int $reports, array $users): array
    {
        $founder = $group->profile_id ? AccountService::get($group->profile_id, true) : null;
        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return [
            'id' => (string) $group->id,
            'name' => (string) $group->name,
            'url' => $group->url(),
            'avatar' => $metadata['avatar']['url'] ?? null,
            'founder' => $founder ? [
                'acct' => $founder['acct'] ?? $founder['username'] ?? null,
                'user_id' => isset($users[$group->profile_id]) ? (string) $users[$group->profile_id] : null,
            ] : null,
            'membership' => $group->is_private ? 'private' : ($group->local_only ? 'local' : 'public'),
            'members' => (int) ($group->approved_count ?? 0),
            'week' => $week,
            'reports' => $reports,
            'status' => $group->status ? 'suspended' : ($group->discoverable ? 'active' : 'hidden'),
            'created_at' => $group->created_at?->toJSON(),
        ];
    }

    /**
     * @param  int[]  $ids
     * @return array<int, int>
     */
    protected function week(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $since = now()->subDays(7);
        $out = [];

        foreach ([GroupPost::class, GroupComment::class] as $model) {
            $counts = $model::query()
                ->whereIn('group_id', $ids)
                ->where('created_at', '>=', $since)
                ->selectRaw('group_id, count(*) as total')
                ->groupBy('group_id')
                ->pluck('total', 'group_id');

            foreach ($counts as $groupId => $total) {
                $out[(int) $groupId] = ($out[(int) $groupId] ?? 0) + (int) $total;
            }
        }

        return $out;
    }

    /**
     * @param  int[]  $ids
     * @return array<int, int>
     */
    protected function openReports(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return GroupReport::query()
            ->whereIn('group_id', $ids)
            ->where('open', true)
            ->selectRaw('group_id, count(*) as total')
            ->groupBy('group_id')
            ->pluck('total', 'group_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    protected function settings(): array
    {
        return [
            'enabled' => GroupService::enabled(),
            'federation' => GroupService::federationEnabled(),
            'create_mode' => GroupService::createMode(),
            'create_max' => GroupService::createMax(),
            'member_max' => GroupService::memberMax(),
            'established_days' => GroupService::ESTABLISHED_DAYS,
        ];
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $since = now()->subDays(7);
            $total = Group::query()->count();
            $closed = Group::query()->where(fn ($w) => $w->where('is_private', true)->orWhere('local_only', true))->count();
            $posts = GroupPost::query()->where('created_at', '>=', $since);
            $comments = GroupComment::query()->where('created_at', '>=', $since);
            $active = (clone $posts)->distinct()->pluck('group_id')
                ->merge((clone $comments)->distinct()->pluck('group_id'))
                ->unique()
                ->count();

            return [
                'total' => $total,
                'week' => Group::query()->where('created_at', '>=', $since)->count(),
                'active' => $active,
                'interactions' => (clone $posts)->count() + (clone $comments)->count(),
                'closed' => $closed,
                'closed_share' => $total ? (int) round(($closed / $total) * 100) : 0,
                'reported' => GroupReport::query()->where('open', true)->distinct()->count('group_id'),
            ];
        });
    }
}
