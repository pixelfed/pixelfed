<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\GroupsPipeline\GroupImageBackfillPipeline;
use App\Jobs\GroupsPipeline\GroupImageClearPipeline;
use App\Jobs\GroupsPipeline\RemoveRemoteGroupPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupImageCopyService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\Groups\GroupRemoteService;
use App\Services\GroupService;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GroupsController extends AdminApiController
{
    public const FILTERS = ['all', 'public', 'local', 'private', 'federated', 'flagged', 'reported'];

    public const REMOTE_FILTERS = ['all', 'lemmy', 'piefed', 'mbin', 'other', 'flagged'];

    public const SCOPES = ['local', 'remote'];

    public const ACTIONS = ['hide', 'show', 'suspend', 'unsuspend', 'sync', 'remove', 'images'];

    public const REMOTE_ACTIONS = ['sync', 'remove', 'images'];

    public const KNOWN_SOFTWARE = ['lemmy', 'piefed', 'mbin'];

    public const SOFTWARE_LIMIT = 20;

    private const PER_PAGE = 25;

    private const STATS_KEY = 'pf:admin:groups:stats:v2';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'groups');

        $scope = $request->input('scope', 'local');
        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(self::SCOPES)],
            'filter' => ['sometimes', Rule::in($scope === 'remote' ? self::REMOTE_FILTERS : self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $remote = ($data['scope'] ?? 'local') === 'remote';
        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = trim((string) ($data['q'] ?? ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $base = Group::query()->where('local', ! $remote)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'delete'));

        $groups = ($remote ? $this->remoteFiltered($base, $filter) : $this->filtered($base, $filter))
            ->when($q !== '', fn ($w) => $w->where(fn ($m) => $m->where('name', 'like', $like)->orWhere('acct', 'like', $like)->orWhere('domain', 'like', $like)))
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

        abort_if(in_array($action, self::REMOTE_ACTIONS, true) && $group->local, 422, 'Only groups from other servers can be synced, copied or removed here.');
        abort_if($group->status === 'delete', 422, 'This group is being removed.');

        if ($action === 'sync') {
            abort_unless(GroupFederationService::remote(), 422, 'Joining groups on other servers is turned off.');
            abort_unless(GroupRemoteService::isRemote($group), 422, 'Lift the suspension first.');
            GroupRemoteService::forceSync($group);
        } elseif ($action === 'images') {
            abort_unless(GroupImageCopyService::active(), 422, 'Turn on image copies in Settings first.');
            abort_unless(GroupFederationService::remote(), 422, 'Turn on joining groups on other servers first.');
            abort_unless(GroupRemoteService::isRemote($group), 422, 'Lift the suspension first.');
            GroupImageBackfillPipeline::dispatch((int) $group->id)->onQueue('groups');
        } elseif ($action === 'remove') {
            $group->status = 'delete';
            $group->discoverable = false;
            $group->saveQuietly();
            GroupMember::query()->where('group_id', $group->id)->pluck('profile_id')->each(fn ($pid) => GroupService::delSelf($group->id, $pid));
            RemoveRemoteGroupPipeline::dispatch((int) $group->id, (int) $actor->profile_id)->onQueue('groups');
        } else {
            match ($action) {
                'hide' => $group->discoverable = false,
                'show' => $group->discoverable = true,
                'suspend' => $group->status = 'suspended',
                'unsuspend' => $group->status = null,
            };

            $group->save();
        }

        GroupService::del($group->id);
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'group.'.$action, 'group', (int) $group->id, ['name' => $group->name, 'acct' => $group->local ? null : $group->acct]);

        $group->loadCount(['members as approved_count' => fn ($m) => $m->where('join_request', false)]);

        return $this->json($this->present(
            $group,
            $this->week([$group->id])[$group->id] ?? 0,
            $this->openReports([$group->id])[$group->id] ?? 0,
            $this->users($group->profile_id ? [(int) $group->profile_id] : [])
        ));
    }

    public function copyImages(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'groups', true);

        abort_unless(GroupImageCopyService::active(), 422, 'Turn on image copies first.');
        abort_unless(GroupFederationService::remote(), 422, 'Turn on joining groups on other servers first.');
        abort_if(GroupImageCopyService::stats()['state'] !== null, 422, 'Wait for the current copy or clear to finish.');

        GroupImageCopyService::setState('copying');
        GroupImageBackfillPipeline::dispatch()->onQueue('groups');
        $this->audit($actor, 'groups.images.copy', null, null, []);

        return $this->json(GroupImageCopyService::stats());
    }

    public function clearImages(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'groups', true);

        abort_if(GroupImageCopyService::stats()['state'] !== null, 422, 'Wait for the current copy or clear to finish.');

        GroupImageCopyService::setState('clearing');
        GroupImageClearPipeline::dispatch()->onQueue('groups');
        $this->audit($actor, 'groups.images.clear', null, null, []);

        return $this->json(GroupImageCopyService::stats());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'groups', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'federation' => 'required|boolean',
            'federation_remote' => 'sometimes|boolean',
            'create_mode' => ['required', Rule::in(GroupService::CREATE_MODES)],
            'create_max' => 'required|integer|min:1|max:1000',
            'member_max' => 'required|integer|min:0|max:1000000',
            'private_software' => 'sometimes|array|max:'.self::SOFTWARE_LIMIT,
            'private_software.*' => ['string', 'max:80', 'regex:/^[A-Za-z0-9_.-]{1,64}(:\d+(\.\d+){0,3})?$/'],
            'busy_level' => ['sometimes', Rule::in(array_keys(GroupNotificationService::BUSY_LEVELS))],
            'milestones' => 'sometimes|boolean',
            'images_storage' => ['sometimes', Rule::in(GroupImageCopyService::STORAGES)],
            'images_avatars' => 'sometimes|boolean',
            'images_photos' => 'sometimes|boolean',
            'images_links' => 'sometimes|boolean',
            'images_keep_days' => ['sometimes', 'integer', Rule::in(GroupImageCopyService::KEEP_DAYS)],
        ], [
            'images_storage.in' => 'Pick Off, This server or Cloud storage.',
        ]);

        if (($data['images_storage'] ?? null) === 'cloud' && GroupImageCopyService::storage() !== 'cloud' && ! GroupImageCopyService::cloudReady()) {
            throw ValidationException::withMessages(['images_storage' => 'Turn on cloud storage in Storage settings first.']);
        }

        $before = $this->settings();
        $mode = $data['create_mode'];

        ConfigCacheService::put('groups.enabled', (bool) $data['enabled']);
        ConfigCacheService::put('groups.federation', (bool) $data['federation']);
        ConfigCacheService::put('groups.acl.create_group.users', in_array($mode, ['everyone', 'established'], true));
        ConfigCacheService::put('groups.acl.create_group.admins', $mode !== 'nobody');
        ConfigCacheService::put('groups.acl.create_group.min_account_days', $mode === 'established' ? GroupService::ESTABLISHED_DAYS : 0);
        ConfigCacheService::put('groups.limits.create_max', (int) $data['create_max']);
        ConfigCacheService::put('groups.limits.member_max', (int) $data['member_max']);

        if (array_key_exists('federation_remote', $data)) {
            ConfigCacheService::put('groups.federation_remote', (bool) $data['federation_remote']);
        }

        if (array_key_exists('private_software', $data)) {
            $software = collect($data['private_software'])
                ->map(fn ($entry) => strtolower(trim((string) $entry)))
                ->filter()
                ->unique(fn ($entry) => explode(':', $entry)[0])
                ->values()
                ->all();
            ConfigCacheService::put('groups.private.software', implode(',', $software));
        }

        if (array_key_exists('busy_level', $data)) {
            ConfigCacheService::put('groups.notifications.busy_level', (string) $data['busy_level']);
        }

        if (array_key_exists('milestones', $data)) {
            ConfigCacheService::put('groups.notifications.milestones_enabled', (bool) $data['milestones']);
        }

        if (array_key_exists('images_storage', $data)) {
            ConfigCacheService::put('groups.images.storage', (string) $data['images_storage']);
        }

        foreach (['avatars', 'photos', 'links'] as $kind) {
            if (array_key_exists('images_'.$kind, $data)) {
                ConfigCacheService::put('groups.images.'.$kind, (bool) $data['images_'.$kind]);
            }
        }

        if (array_key_exists('images_keep_days', $data)) {
            ConfigCacheService::put('groups.images.keep_days', (int) $data['images_keep_days']);
        }

        Cache::forget(Config::CACHE_KEY);

        $after = $this->settings();
        $this->audit($actor, 'settings.groups', null, null, ['from' => Arr::except($before, ['images']), 'to' => Arr::except($after, ['images'])]);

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
            'federated' => $query->where('activitypub', true)->where('local_only', false)->whereNotNull('slug'),
            'flagged' => $query->where(fn ($w) => $w->whereNotNull('status')->orWhere('discoverable', false)),
            'reported' => $query->whereIn('id', GroupReport::query()->where('open', true)->select('group_id')),
            default => $query,
        };
    }

    /**
     * @param  Builder<Group>  $query
     * @return Builder<Group>
     */
    protected function remoteFiltered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'lemmy', 'piefed', 'mbin' => $query->where('metadata->software', $filter),
            'other' => $query->where(fn ($w) => $w->whereNull('metadata->software')->orWhereNotIn('metadata->software', self::KNOWN_SOFTWARE)),
            'flagged' => $query->where(fn ($w) => $w->whereNotNull('status')->orWhere('discoverable', false)),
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
            'avatar' => $metadata['avatar']['copy'] ?? $metadata['avatar']['url'] ?? null,
            'founder' => $founder ? [
                'acct' => $founder['acct'] ?? $founder['username'] ?? null,
                'user_id' => isset($users[$group->profile_id]) ? (string) $users[$group->profile_id] : null,
            ] : null,
            'membership' => $group->is_private ? 'private' : ($group->local_only ? 'local' : 'public'),
            'members' => (int) ($group->approved_count ?? 0),
            'week' => $week,
            'reports' => $reports,
            'status' => $group->status === 'delete' ? 'removing' : ($group->status ? 'suspended' : ($group->discoverable ? 'active' : 'hidden')),
            'created_at' => $group->created_at?->toJSON(),
            'remote' => $group->local ? null : [
                'acct' => $group->acct,
                'host' => (string) $group->domain,
                'software' => is_string($metadata['software'] ?? null) ? (GroupPrivacyService::NAMES[$metadata['software']] ?? ucfirst($metadata['software'])) : null,
                'url' => is_string($metadata['url'] ?? null) ? $metadata['url'] : $group->remote_url,
                'members_there' => is_numeric($metadata['member_count'] ?? null) ? (int) $metadata['member_count'] : null,
                'synced_at' => $group->remote_fetched_at?->toJSON(),
            ],
            'handle' => $group->local && GroupFederationService::federates($group) ? $group->slug.'@'.config('pixelfed.domain.app') : null,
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
            'federation_remote' => GroupService::remoteFederationEnabled(),
            'activitypub' => (bool) config_cache('federation.activitypub.enabled'),
            'create_mode' => GroupService::createMode(),
            'create_max' => GroupService::createMax(),
            'member_max' => GroupService::memberMax(),
            'established_days' => GroupService::ESTABLISHED_DAYS,
            'private_software' => collect(GroupPrivacyService::rules())
                ->map(fn ($version, $name) => $version ? $name.':'.$version : $name)
                ->values()
                ->all(),
            'busy_level' => array_key_exists((string) config_cache('groups.notifications.busy_level'), GroupNotificationService::BUSY_LEVELS)
                ? (string) config_cache('groups.notifications.busy_level')
                : 'normal',
            'milestones' => (bool) config_cache('groups.notifications.milestones_enabled'),
            'images_storage' => GroupImageCopyService::storage(),
            'images_avatars' => GroupImageCopyService::switches()['avatars'],
            'images_photos' => GroupImageCopyService::switches()['photos'],
            'images_links' => GroupImageCopyService::switches()['links'],
            'images_keep_days' => GroupImageCopyService::keepDays(),
            'cloud_ready' => GroupImageCopyService::cloudReady(),
            'images' => GroupImageCopyService::stats(),
        ];
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $since = now()->subDays(7);
            $total = Group::query()->where('local', true)->count();
            $closed = Group::query()->where('local', true)->where(fn ($w) => $w->where('is_private', true)->orWhere('local_only', true))->count();
            $remote = Group::query()->where('local', false)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'delete'));
            $posts = GroupPost::query()->where('created_at', '>=', $since);
            $comments = GroupComment::query()->where('created_at', '>=', $since);
            $active = (clone $posts)->distinct()->pluck('group_id')
                ->merge((clone $comments)->distinct()->pluck('group_id'))
                ->unique()
                ->count();

            return [
                'total' => $total,
                'week' => Group::query()->where('local', true)->where('created_at', '>=', $since)->count(),
                'remote' => (clone $remote)->count(),
                'remote_people' => GroupMember::query()
                    ->whereIn('group_id', (clone $remote)->select('id'))
                    ->where('join_request', false)
                    ->distinct()
                    ->count('profile_id'),
                'active' => $active,
                'interactions' => (clone $posts)->count() + (clone $comments)->count(),
                'closed' => $closed,
                'closed_share' => $total ? (int) round(($closed / $total) * 100) : 0,
                'reported' => GroupReport::query()->where('open', true)->distinct()->count('group_id'),
            ];
        });
    }
}
