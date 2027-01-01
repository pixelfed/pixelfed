<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupDiscoverService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupFeedLayoutService;
use App\Services\Groups\GroupHandleService;
use App\Services\Groups\GroupMentionService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\Groups\GroupRemoteService;
use App\Services\Groups\GroupSearchService;
use App\Services\Groups\GroupSeenService;
use App\Services\Groups\GroupVideoService;
use App\Services\GroupService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GroupsController extends GroupsApiController
{
    const NAME_LENGTH = 60;

    const DESCRIPTION_LENGTH = 500;

    public function config(Request $request): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $owned = $user ? Group::whereProfileId($user->profile_id)->whereNull('status')->count() : 0;

        return response()->json([
            'can_create' => $user ? GroupService::canCreate($user, $owned) : false,
            'limits' => [
                'groups' => $user?->is_admin ? null : GroupService::createMax(),
                'members' => GroupService::memberMax() ?: null,
                'owned' => $owned,
                'name' => self::NAME_LENGTH,
                'description' => self::DESCRIPTION_LENGTH,
                'avatar' => (int) config('pixelfed.max_avatar_size'),
                'header' => (int) config('pixelfed.max_photo_size'),
                'comment' => GroupCommentsController::MAX_LENGTH,
                'comment_warning' => GroupCommentsController::MAX_SPOILER,
                'photo' => (int) config_cache('pixelfed.max_photo_size'),
                'alt' => (int) config_cache('pixelfed.max_altext_length'),
                'handle' => GroupHandleService::MAX,
                'media' => GroupPostsController::MAX_MEDIA,
                'videos' => GroupVideoService::limit(),
            ],
            'media_types' => [...GroupPostsController::PHOTO_TYPES, ...GroupVideoService::types()],
            'federation' => GroupFederationService::remote(),
            'private_software' => GroupPrivacyService::allowed(),
            'domain' => (string) config('pixelfed.domain.app'),
            'categories' => GroupApiService::categories(),
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request);

        $limit = $this->limit($request, 40);
        $page = max(1, (int) $request->input('cursor', 1));

        $ids = GroupMember::join('groups', 'groups.id', '=', 'group_members.group_id')
            ->where('group_members.profile_id', $user->profile_id)
            ->where('group_members.join_request', false)
            ->whereNull('groups.status')
            ->whereNull('groups.deleted_at')
            ->orderByDesc('groups.last_active_at')
            ->orderByDesc('groups.id')
            ->forPage($page, $limit + 1)
            ->pluck('groups.id');

        return $this->respond(
            GroupApiService::groups($ids->take($limit), (int) $user->profile_id),
            $ids->count() > $limit ? (string) ($page + 1) : null
        );
    }

    public function activity(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request, ['q' => 'sometimes|nullable|string|max:100']);

        $pid = (int) $user->profile_id;
        $limit = $this->limit($request, 40);
        $page = max(1, (int) $request->input('cursor', 1));
        $search = trim((string) $request->input('q', ''));

        $rows = GroupSeenService::page($pid, $page, $limit, $search === '' ? null : $search);
        $shown = $rows->take($limit);

        return $this->respond(
            GroupSeenService::present(
                GroupApiService::groups($shown->pluck('id'), $pid),
                GroupSeenService::activity($shown, $pid)
            ),
            $rows->count() > $limit ? (string) ($page + 1) : null
        );
    }

    public function seen(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        return response()->json(['updated' => GroupSeenService::markAll((int) $user->profile_id)]);
    }

    public function discover(Request $request): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $this->validatePage($request, [
            'category' => 'sometimes|nullable|integer|min:1',
            'sort' => 'sometimes|in:popular,new,active',
            'scope' => 'sometimes|in:here,elsewhere',
            'recent' => 'sometimes|boolean',
            'exclude_joined' => 'sometimes|boolean',
        ]);

        $pid = $user ? (int) $user->profile_id : null;
        $limit = $this->limit($request, 18);
        $page = max(1, (int) $request->input('cursor', 1));
        $skip = GroupDiscoverService::excluded($pid, $request->boolean('exclude_joined'));

        if ($request->input('scope') === 'elsewhere') {
            $ids = Group::query()->whereNull('status')
                ->where('local', false)
                ->whereDiscoverable(true)
                ->when($skip, fn ($q) => $q->whereNotIn('id', $skip))
                ->whereHas('members', fn ($q) => $q->whereJoinRequest(false)->whereLocalProfile(true))
                ->withCount(['members as joined_count' => fn ($q) => $q->whereJoinRequest(false)->whereLocalProfile(true)])
                ->orderByDesc('joined_count')
                ->orderByDesc('id')
                ->forPage($page, $limit + 1)
                ->pluck('id');

            return $this->respond(
                GroupApiService::groups($ids->take($limit), $pid),
                $ids->count() > $limit ? (string) ($page + 1) : null
            );
        }

        $query = Group::whereNull('status')
            ->where('local', true)
            ->whereDiscoverable(true)
            ->when($skip, fn ($q) => $q->whereNotIn('id', $skip))
            ->when($request->filled('category'), fn ($q) => $q->whereCategoryId($request->input('category')))
            ->when($request->boolean('recent'), fn ($q) => $q->where('created_at', '>=', now()->subDays(GroupDiscoverService::RECENT_DAYS)));

        $sort = $request->input('sort', 'popular');

        if ($sort === 'new') {
            $query->orderByDesc('id');
        } else {
            if ($sort === 'active') {
                $query->orderByDesc(GroupDiscoverService::recentPosts());
            }

            $query->withCount(['members as joined_count' => fn ($q) => $q->whereJoinRequest(false)])
                ->orderByDesc('joined_count')
                ->orderByDesc('id');
        }

        $ids = $query->forPage($page, $limit + 1)->pluck('id');

        return $this->respond(
            GroupApiService::groups($ids->take($limit), $pid),
            $ids->count() > $limit ? (string) ($page + 1) : null
        );
    }

    public function feed(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request, ['group_id' => 'sometimes|nullable|integer|min:1']);

        $groupIds = GroupMember::join('groups', 'groups.id', '=', 'group_members.group_id')
            ->where('group_members.profile_id', $user->profile_id)
            ->where('group_members.join_request', false)
            ->whereNull('groups.status')
            ->whereNull('groups.deleted_at')
            ->pluck('groups.id');

        if ($request->filled('group_id')) {
            $groupIds = $groupIds->filter(fn ($id) => (int) $id === (int) $request->input('group_id'))->values();
        }

        if ($groupIds->isEmpty()) {
            return $this->respond([], null);
        }

        if ($request->filled('group_id') && ! $request->filled('cursor')) {
            GroupSeenService::mark((int) $groupIds->first(), (int) $user->profile_id);
        }

        $filtered = $this->filtered($user);

        $page = GroupPost::whereIn('group_id', $groupIds->all())
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 10));

        return $this->respond(
            GroupApiService::posts($page->items(), (int) $user->profile_id, true),
            $this->cursor($page)
        );
    }

    public function feedLayout(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        return response()->json(['layout' => GroupFeedLayoutService::get((int) $user->id)]);
    }

    public function updateFeedLayout(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'layout' => ['required', 'string', Rule::in(GroupFeedLayoutService::LAYOUTS)],
        ]);

        return response()->json(['layout' => GroupFeedLayoutService::set((int) $user->id, (string) $request->input('layout'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $owned = Group::whereProfileId($user->profile_id)->whereNull('status')->count();

        abort_unless(GroupService::canCreate($user, $owned), 403, 'You cannot create more groups.');

        $this->validate($request, [
            'name' => 'required|string|min:2|max:'.self::NAME_LENGTH,
            'description' => 'sometimes|nullable|string|max:'.self::DESCRIPTION_LENGTH,
            'membership' => 'required|in:public,local,private',
            'handle' => 'sometimes|nullable|string|max:40',
            'category' => ['sometimes', 'nullable', Rule::in(collect(GroupApiService::categories())->pluck('id')->all())],
            'discoverable' => 'sometimes|boolean',
            'sensitive' => 'sometimes|boolean',
            'avatar' => 'sometimes|nullable|image|mimes:jpeg,png,webp|max:'.(int) config('pixelfed.max_avatar_size'),
            'header' => 'sometimes|nullable|image|mimes:jpeg,png,webp|max:'.(int) config('pixelfed.max_photo_size'),
        ]);

        $name = trim(strip_tags((string) $request->input('name')));
        abort_if(mb_strlen($name) < 2, 422, 'Give your group a name.');

        $membership = $request->input('membership');
        $pid = (int) $user->profile_id;
        $handle = GroupHandleService::normalize($request->input('handle'));

        if ($handle !== '' && $problem = GroupHandleService::problem($handle)) {
            return $this->invalid('handle', $problem);
        }

        $group = new Group;
        $group->profile_id = $pid;
        $group->name = $name;
        $group->description = $request->filled('description') ? e(trim((string) $request->input('description'))) : null;
        $group->category_id = $request->filled('category') ? (int) $request->input('category') : 1;
        $group->is_private = $membership === 'private';
        $group->local_only = $membership === 'local';
        $group->discoverable = $request->boolean('discoverable', true);
        $group->is_nsfw = $request->boolean('sensitive');
        $group->activitypub = (int) ($membership !== 'local');
        $group->slug = $handle !== '' ? $handle : GroupHandleService::fromName($name);
        $group->last_active_at = now();
        $group->save();

        $metadata = [];

        foreach (['avatar', 'header'] as $kind) {
            $file = $request->file($kind);

            if ($file instanceof UploadedFile) {
                $metadata[$kind] = $this->storeImage($group, $file, $kind);
            }
        }

        if ($metadata) {
            $group->metadata = $metadata;
            $group->saveQuietly();
        }

        $member = new GroupMember;
        $member->group_id = $group->id;
        $member->profile_id = $pid;
        $member->role = 'founder';
        $member->local_group = true;
        $member->local_profile = true;
        $member->join_request = false;
        $member->approved_at = now();
        $member->save();

        GroupService::log($group->id, $pid, 'group:created');
        GroupService::log($group->id, $pid, 'group:joined', null, GroupMember::class, $member->id);
        GroupService::delSelf($group->id, $pid);

        return response()->json(GroupApiService::group($group->id, $pid), 201);
    }

    public function search(Request $request): JsonResponse
    {
        $user = $this->optionalViewer($request);

        $this->validate($request, [
            'q' => 'required|string|min:2|max:300',
            'remote' => 'sometimes|boolean',
        ]);

        $q = trim((string) $request->input('q'));
        $pid = $user ? (int) $user->profile_id : null;
        $remote = null;

        if (GroupRemoteService::looksRemote($q)) {
            $found = $user && GroupFederationService::remote() ? GroupRemoteService::resolve($q) : null;
            $remote = $found && ! GroupService::isBlocked($found->id, $pid) ? GroupApiService::group($found->id, $pid) : null;
        } elseif (preg_match(GroupRemoteService::HANDLE, $q) || str_starts_with(strtolower($q), 'https://')) {
            $found = GroupRemoteService::resolve($q);
            $remote = $found && $found->local ? GroupApiService::group($found->id, $pid) : null;
        }

        $groups = [];

        if (! $request->boolean('remote')) {
            $ids = collect(GroupSearchService::named($q, $pid))->reject(fn ($id) => $remote && (string) $id === $remote['id']);

            $groups = GroupApiService::groups($ids, $pid);
        }

        return response()->json([
            'remote' => $remote,
            'groups' => $groups,
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $user = $this->optionalViewer($request);

        $this->validate($request, [
            'acct' => 'required|string|max:320',
            'resolve' => 'sometimes|boolean',
        ]);

        $acct = ltrim(trim((string) $request->input('acct')), '!@');
        [$name, $host] = array_pad(explode('@', $acct, 2), 2, null);
        $host = $host !== null && ! Helpers::isLocalDomain(strtolower($host)) ? strtolower($host) : null;

        $valid = $host === null
            ? (bool) preg_match(GroupMentionService::LOCAL, strtolower((string) $name))
            : (bool) preg_match(GroupRemoteService::HANDLE, '!'.$name.'@'.$host);

        abort_unless($valid, 404, 'Record not found');

        $group = $user && $request->boolean('resolve')
            ? GroupMentionService::resolve((string) $name, $host)
            : GroupMentionService::find((string) $name, $host);

        abort_unless($group, 404, 'Record not found');

        $group = $this->visibleTo($group->id, $user);
        $res = GroupApiService::group($group->id, $user ? (int) $user->profile_id : null);

        abort_unless($res, 404, 'Record not found');

        return response()->json($res);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->visibleTo($id, $user);
        $pid = $user ? (int) $user->profile_id : null;

        GroupRemoteService::refreshIfStale($group);

        $res = GroupApiService::group($group->id, $pid);
        abort_unless($res, 404, 'Record not found');

        $res['members_preview'] = $pid && $this->canSeeMembers($group, $user)
            ? GroupApiService::memberPreview($group->id, $pid)
            : null;

        return response()->json($res);
    }

    public function topics(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);

        return response()->json(GroupApiService::topics($group->id));
    }

    public function join(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->viewable($id, $user);
        $pid = (int) $user->profile_id;

        $existing = GroupMember::whereGroupId($group->id)->whereProfileId($pid)->first();

        if ($existing) {
            abort_if($existing->join_request && $existing->rejected_at, 422, 'Your request to join was not approved.');

            return response()->json(GroupApiService::group($group->id, $pid));
        }

        if (! $group->local) {
            abort_unless(GroupRemoteService::isRemote($group) && GroupFederationService::remote(), 422, 'This group can not be joined from here.');
            abort_if(GroupService::getRejoinTimeout($group->id, $pid), 422, 'You can join this group again 24 hours after leaving or cancelling a request.');

            GroupRemoteService::join($group, $user);

            return response()->json(GroupApiService::group($group->id, $pid));
        }

        abort_if($group->local_only && $user->profile?->domain, 403, 'Only people on this server can join.');
        abort_if(! $group->is_private && GroupService::isFull($group), 422, 'This group is full.');
        abort_if(
            ! $user->is_admin && GroupService::getRejoinTimeout($group->id, $pid),
            422,
            'You can join this group again 24 hours after leaving or cancelling a request.'
        );

        $member = new GroupMember;
        $member->group_id = $group->id;
        $member->profile_id = $pid;
        $member->role = 'member';
        $member->local_group = true;
        $member->local_profile = true;
        $member->join_request = (bool) $group->is_private;
        $member->approved_at = $group->is_private ? null : now();
        $member->save();

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $pid);

        if ($member->join_request) {
            GroupNotificationService::notifyAdmins($group, $pid, 'group:join:request');
        }

        GroupService::log(
            $group->id,
            $pid,
            $member->join_request ? 'group:join:request' : 'group:joined',
            null,
            GroupMember::class,
            $member->id
        );

        return response()->json(GroupApiService::group($group->id, $pid));
    }

    public function cancelRequest(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->findGroup($id);
        $pid = (int) $user->profile_id;

        $member = GroupMember::whereGroupId($group->id)
            ->whereProfileId($pid)
            ->whereJoinRequest(true)
            ->whereNull('rejected_at')
            ->first();

        abort_unless($member, 404, 'Record not found');

        if (GroupRemoteService::isRemote($group)) {
            GroupRemoteService::leave($group, $member);
        } else {
            $member->delete();
        }

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $pid);
        GroupService::setRejoinTimeout($group->id, $pid);
        GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class, $pid);
        GroupService::log($group->id, $pid, 'group:join:cancelled');

        return response()->json(GroupApiService::group($group->id, $pid));
    }

    public function leave(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $pid = (int) $user->profile_id;

        abort_if((int) $group->profile_id === $pid, 422, 'The founder of a group cannot leave it.');

        $member = GroupMember::whereGroupId($group->id)->whereProfileId($pid)->first();

        if ($member && GroupRemoteService::isRemote($group)) {
            GroupRemoteService::leave($group, $member);
        } else {
            GroupMember::whereGroupId($group->id)->whereProfileId($pid)->delete();
        }

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $pid);
        GroupService::setRejoinTimeout($group->id, $pid);
        GroupService::log($group->id, $pid, 'group:left');

        return response()->json(GroupApiService::group($group->id, $pid));
    }

    protected function storeImage(Group $group, UploadedFile $file, string $kind): array
    {
        $length = $group->is_private ? 12 : 4;
        $name = $kind.'_'.strtolower(Str::random($length)).'.'.$file->extension();
        $path = $file->storePubliclyAs('public/g/'.$group->id.'/meta', $name);

        return [
            'path' => $path,
            'url' => url(Storage::url($path)),
            'updated_at' => now()->toAtomString(),
        ];
    }
}
