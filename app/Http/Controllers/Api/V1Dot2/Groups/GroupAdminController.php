<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\MemberJoinApprovedPipeline;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupInteraction;
use App\Models\GroupInvitation;
use App\Models\GroupLimit;
use App\Models\GroupMember;
use App\Models\GroupReport;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupHandleService;
use App\Services\Groups\GroupModerationService;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GroupAdminController extends GroupsApiController
{
    const LIMIT_KEYS = ['can_post', 'can_comment', 'can_like'];

    const LOG_TYPES = [
        'group:created',
        'group:settings:updated',
        'group:joined',
        'group:left',
        'group:join:approved',
        'group:join:rejected',
        'group:join:declined',
        'group:member:role',
        'group:member:removed',
        'group:block:user',
        'group:unblock:user',
        'group:member-limits:updated',
        'group:report:create',
        'group:report:resolved',
        'group:status:deleted',
        'group:comment:deleted',
        'group:invite:accepted',
        'group:status:pinned',
        'group:status:unpinned',
        'group:status:locked',
        'group:status:unlocked',
    ];

    public function summary(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->joined($id, $user);

        abort_unless($this->canModerate($group, $user), 403, 'Only group admins and moderators can do that.');

        return response()->json([
            'role' => $this->role($group, $user),
            'requests' => $this->canManage($group, $user)
                ? GroupMember::whereGroupId($group->id)->whereJoinRequest(true)->whereNull('rejected_at')->count()
                : 0,
            'reports' => GroupReport::whereGroupId($group->id)->whereOpen(true)->distinct()->count('item_id'),
            'handle_locked' => GroupHandleService::locked($group),
            'remote_members' => GroupMember::whereGroupId($group->id)->whereLocalProfile(false)->whereJoinRequest(false)->count(),
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->managed($id, $user);

        $this->validate($request, [
            'name' => 'sometimes|string|min:2|max:'.GroupsController::NAME_LENGTH,
            'description' => 'sometimes|nullable|string|max:'.GroupsController::DESCRIPTION_LENGTH,
            'membership' => 'sometimes|in:public,local,private',
            'handle' => 'sometimes|string|max:40',
            'federated' => 'sometimes|boolean',
            'category' => ['sometimes', Rule::in(collect(GroupApiService::categories())->pluck('id')->all())],
            'discoverable' => 'sometimes|boolean',
            'sensitive' => 'sometimes|boolean',
            'avatar' => 'sometimes|nullable|image|mimes:jpeg,png,webp|max:'.(int) config('pixelfed.max_avatar_size'),
            'header' => 'sometimes|nullable|image|mimes:jpeg,png,webp|max:'.(int) config('pixelfed.max_photo_size'),
            'remove_avatar' => 'sometimes|boolean',
            'remove_header' => 'sometimes|boolean',
            'signed_in_only' => 'sometimes|boolean',
            'hide_members' => 'sometimes|boolean',
            'media_layout' => 'sometimes|string|in:'.implode(',', GroupApiService::MEDIA_LAYOUTS),
            'remote_posting' => 'sometimes|string|in:'.implode(',', GroupFederationService::REMOTE_POSTING),
            'open_interactions' => 'sometimes|boolean',
            'pinned_layout' => 'sometimes|string|in:'.implode(',', GroupModerationService::PINNED_LAYOUTS),
        ]);

        $changed = [];

        if ($request->has('name')) {
            $name = trim(strip_tags((string) $request->input('name')));
            abort_if(mb_strlen($name) < 2, 422, 'Give your group a name.');
            if ($name !== $group->name) {
                $group->name = $name;
                $changed[] = 'name';
            }
        }

        if ($request->has('description')) {
            $description = trim((string) $request->input('description'));
            $group->description = $description === '' ? null : e($description);
        }

        if ($request->has('handle')) {
            $handle = GroupHandleService::normalize($request->input('handle'));

            if ($handle !== $group->slug) {
                if (GroupHandleService::locked($group)) {
                    return $this->invalid('handle', 'The handle is locked because people on other servers have joined.');
                }

                if ($problem = GroupHandleService::problem($handle, (int) $group->id)) {
                    return $this->invalid('handle', $problem);
                }

                $group->slug = $handle;
                $changed[] = 'handle';
            }
        }

        if ($request->filled('category')) {
            $group->category_id = (int) $request->input('category');
        }

        if ($request->has('discoverable')) {
            $group->discoverable = (int) $request->boolean('discoverable');
        }

        if ($request->has('sensitive')) {
            $group->is_nsfw = (int) $request->boolean('sensitive');
        }

        $approved = 0;

        if ($request->filled('membership')) {
            $membership = $request->input('membership');
            $wasPrivate = (bool) $group->is_private;
            $wasLocal = (bool) $group->local_only;
            $group->is_private = (int) ($membership === 'private');
            $group->local_only = (int) ($membership === 'local');
            if ($membership === 'local') {
                $group->activitypub = 0;
            } elseif ($wasLocal) {
                $group->activitypub = 1;
            }

            if ($wasPrivate && $membership !== 'private') {
                $approved = $this->approvePending($group, $user);
            }
        }

        if ($request->has('federated') && ! $group->local_only) {
            $group->activitypub = (int) $request->boolean('federated');
        }

        $names = [
            'activitypub' => 'federation',
            'description' => 'description',
            'category_id' => 'category',
            'discoverable' => 'discoverable',
            'is_nsfw' => 'sensitive',
            'is_private' => 'membership',
            'local_only' => 'membership',
        ];

        foreach ($names as $column => $label) {
            if ($group->isDirty($column)) {
                $changed[] = $label;
            }
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        foreach (['signed_in_only', 'hide_members'] as $flag) {
            if ($request->has($flag) && (bool) ($metadata[$flag] ?? false) !== $request->boolean($flag)) {
                $metadata[$flag] = $request->boolean($flag);
                $changed[] = $flag === 'signed_in_only' ? 'visibility' : 'members';
            }
        }

        if ($request->filled('media_layout') && GroupApiService::mediaLayout($group) !== $request->input('media_layout')) {
            $metadata['media_layout'] = (string) $request->input('media_layout');
            $changed[] = 'media';
        }

        if ($request->filled('remote_posting') && GroupFederationService::remotePosting($group) !== $request->input('remote_posting')) {
            $metadata['remote_posting'] = (string) $request->input('remote_posting');
            $changed[] = 'posting';
        }

        if ($request->has('open_interactions') && (bool) ($metadata['open_interactions'] ?? false) !== $request->boolean('open_interactions')) {
            $metadata['open_interactions'] = $request->boolean('open_interactions');
            $changed[] = 'interactions';
        }

        if ($request->filled('pinned_layout') && GroupModerationService::pinnedLayout($group) !== $request->input('pinned_layout')) {
            $metadata['pinned_layout'] = (string) $request->input('pinned_layout');
            $changed[] = 'pinned';
        }

        foreach (['avatar', 'header'] as $kind) {
            $file = $request->file($kind);

            if ($file instanceof UploadedFile) {
                $this->removeImage($metadata[$kind] ?? null);
                $metadata[$kind] = $this->storeImage($group, $file, $kind);
                $changed[] = $kind;
            } elseif ($request->boolean('remove_'.$kind) && isset($metadata[$kind])) {
                $this->removeImage($metadata[$kind]);
                unset($metadata[$kind]);
                $changed[] = $kind;
            }
        }

        $group->metadata = $metadata ?: null;
        $group->save();

        GroupService::del($group->id);

        if (array_intersect($changed, ['name', 'description', 'handle', 'avatar', 'header', 'sensitive', 'discoverable', 'membership'])) {
            GroupFederationService::actorUpdated($group);
        }

        GroupService::log(
            $group->id,
            (int) $user->profile_id,
            'group:settings:updated',
            ['changed' => array_values(array_unique($changed)), 'approved' => $approved]
        );

        return response()->json(GroupApiService::group($group->id, (int) $user->profile_id));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);

        abort_unless($this->role($group, $user) === 'founder', 403, 'Only the founder can delete this group.');

        $this->validate($request, [
            'name' => 'required|string',
        ]);

        abort_unless(trim((string) $request->input('name')) === $group->name, 422, 'Type the group name exactly to confirm.');

        GroupService::log($group->id, (int) $user->profile_id, 'group:deleted');

        $group->status = 'delete';
        $group->discoverable = false;
        $group->save();

        GroupInvitation::whereGroupId($group->id)->delete();
        GroupNotificationService::forget('group:invite', (int) $group->id, Group::class);
        GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class);

        GroupMember::whereGroupId($group->id)
            ->pluck('profile_id')
            ->each(fn ($pid) => GroupService::delSelf($group->id, $pid));

        GroupService::del($group->id);

        return response()->json(['id' => (string) $group->id, 'deleted' => true]);
    }

    public function updateRole(Request $request, $id, $profileId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->managed($id, $user);

        $this->validate($request, [
            'role' => 'required|in:admin,moderator,member',
        ]);

        $member = $this->member($group, $profileId);
        $role = $request->input('role');
        $actorRole = $this->role($group, $user);

        abort_if($member->role === 'founder', 422, 'The founder role cannot be changed.');
        abort_if((int) $member->profile_id === (int) $user->profile_id, 422, 'You cannot change your own role.');
        abort_if(
            $actorRole !== 'founder' && ($member->role === 'admin' || $role === 'admin'),
            403,
            'Only the founder can add or remove admins.'
        );
        abort_if(
            $role === 'admin' && ! $member->local_profile,
            422,
            'People on other servers can be moderators, not admins.'
        );

        if ($member->role !== $role) {
            $previous = $member->role;
            $member->role = $role;
            $member->save();

            $wasModerator = in_array($previous, GroupApiService::MODERATOR_ROLES, true);
            $isModerator = in_array($role, GroupApiService::MODERATOR_ROLES, true);

            if ($wasModerator !== $isModerator) {
                GroupFederationService::moderatorChanged($group, $member, (int) $user->profile_id, $isModerator);
            }

            GroupService::del($group->id);
            GroupService::delSelf($group->id, $member->profile_id);
            GroupService::log(
                $group->id,
                (int) $user->profile_id,
                'group:member:role',
                ['profile_id' => (string) $member->profile_id, 'role' => $role, 'previous' => $previous],
                GroupMember::class,
                $member->id
            );

            if ($role !== 'member') {
                GroupNotificationService::notify(
                    (int) $member->profile_id,
                    (int) $user->profile_id,
                    'group:role',
                    (int) $group->id,
                    Group::class,
                    $role
                );
            }
        }

        return response()->json($this->memberPayload($member));
    }

    public function remove(Request $request, $id, $profileId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->managed($id, $user);
        $member = $this->member($group, $profileId);

        $this->guardTarget($group, $user, $member);

        $member->delete();
        GroupFederationService::memberRemoved($member);

        GroupLimit::whereGroupId($group->id)->whereProfileId($member->profile_id)->delete();
        GroupService::clearInteractionLimits($group->id, $member->profile_id);
        GroupService::del($group->id);
        GroupService::delSelf($group->id, $member->profile_id);
        GroupService::log(
            $group->id,
            (int) $user->profile_id,
            'group:member:removed',
            ['profile_id' => (string) $member->profile_id]
        );

        return response()->json(['profile_id' => (string) $member->profile_id, 'removed' => true]);
    }

    public function blocks(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->managed($id, $user);
        $this->validatePage($request);

        $page = GroupBlock::whereGroupId($group->id)
            ->whereIsUser(true)
            ->whereNotNull('profile_id')
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 30));

        $data = collect($page->items())
            ->map(function (GroupBlock $block) {
                $account = AccountService::get($block->profile_id, true);

                return $account ? [
                    'id' => (string) $block->id,
                    'account' => $account,
                    'reason' => $block->reason,
                    'created_at' => $block->created_at?->toAtomString(),
                ] : null;
            })
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    public function block(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);

        abort_unless($group->local && $this->canModerate($group, $user), 403, 'Only group moderators can do that.');

        $this->validate($request, [
            'profile_id' => 'required_without:username|nullable|integer|min:1',
            'username' => 'required_without:profile_id|nullable|string|max:120',
            'reason' => 'sometimes|nullable|string|max:255',
            'remove_content' => 'sometimes|boolean',
        ]);

        $profile = $request->filled('profile_id')
            ? Profile::whereNull('status')->find($request->input('profile_id'))
            : Profile::whereNull('status')->whereUsername(ltrim((string) $request->input('username'), '@'))->first();

        abort_unless($profile, 422, 'We could not find that account.');
        abort_if((int) $profile->id === (int) $user->profile_id, 422, 'You cannot block yourself.');

        $member = GroupMember::whereGroupId($group->id)->whereProfileId($profile->id)->first();

        if ($member) {
            $this->guardTarget($group, $user, $member);
        }

        abort_unless(
            $this->canManage($group, $user) || GroupModerationService::outranks($group, (int) $user->profile_id, (int) $profile->id),
            403,
            'Moderators can only block members.'
        );

        $already = GroupBlock::whereGroupId($group->id)->whereProfileId($profile->id)->whereIsUser(true)->exists();
        $reason = $request->filled('reason') ? (string) $request->input('reason') : null;
        $removeContent = $request->boolean('remove_content');

        [$block, $removed] = GroupModerationService::block($group, $profile, (int) $user->profile_id, $reason, $removeContent);

        if ($removed && ! $removed->local_profile) {
            GroupFederationService::memberRemoved($removed);
        }

        if (! $already) {
            GroupFederationService::blocked($group, $profile, (int) $user->profile_id, $removeContent, $block->reason);
        }

        $account = AccountService::get($profile->id, true);

        return response()->json([
            'id' => (string) $block->id,
            'account' => $account,
            'reason' => $block->reason,
            'created_at' => $block->created_at?->toAtomString(),
        ]);
    }

    public function unblock(Request $request, $id, $blockId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->managed($id, $user);

        $block = GroupBlock::whereGroupId($group->id)->whereIsUser(true)->find($blockId);
        abort_unless($block, 404, 'Record not found');

        $target = $block->profile_id ? Profile::query()->find($block->profile_id) : null;

        GroupModerationService::unblock($group, $block, (int) $user->profile_id);

        if ($target) {
            GroupFederationService::unblocked($group, $target, (int) $user->profile_id);
        }

        return response()->json(['id' => (string) $blockId, 'deleted' => true]);
    }

    public function limits(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->managed($id, $user);

        $data = GroupLimit::whereGroupId($group->id)
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(function (GroupLimit $limit) use ($group) {
                $account = AccountService::get($limit->profile_id, true);

                if (! $account || ! GroupService::isMember($group->id, $limit->profile_id)) {
                    return null;
                }

                return [
                    'account' => $account,
                    'limits' => $this->normalizeLimits($limit->limits),
                    'updated_at' => $limit->updated_at?->toAtomString(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json($data);
    }

    public function updateLimits(Request $request, $id, $profileId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->managed($id, $user);
        $member = $this->member($group, $profileId);

        $this->guardTarget($group, $user, $member);

        $this->validate($request, [
            'can_post' => 'required|boolean',
            'can_comment' => 'required|boolean',
            'can_like' => 'required|boolean',
        ]);

        $limits = [];
        foreach (self::LIMIT_KEYS as $key) {
            $limits[$key] = $request->boolean($key);
        }

        $existing = GroupLimit::whereGroupId($group->id)->whereProfileId($member->profile_id)->first();
        $previous = $existing ? $this->normalizeLimits($existing->limits) : null;

        if (! in_array(false, $limits, true)) {
            $existing?->delete();
        } else {
            abort_if(
                ! $existing && GroupLimit::whereGroupId($group->id)->count() >= 100,
                422,
                'This group has reached the limit of 100 restricted members.'
            );
            $limit = $existing ?? new GroupLimit;
            $limit->group_id = $group->id;
            $limit->profile_id = $member->profile_id;
            $limit->limits = $limits;
            $limit->save();
        }

        GroupService::clearInteractionLimits($group->id, $member->profile_id);
        GroupService::log(
            $group->id,
            (int) $user->profile_id,
            'group:member-limits:updated',
            ['profile_id' => (string) $member->profile_id, 'previousLimits' => $previous, 'newLimits' => $limits]
        );

        return response()->json([
            'account' => AccountService::get($member->profile_id, true),
            'limits' => $limits,
            'updated_at' => now()->toAtomString(),
        ]);
    }

    public function activity(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->managed($id, $user);
        $this->validatePage($request);

        $page = GroupInteraction::whereGroupId($group->id)
            ->whereIn('type', self::LOG_TYPES)
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 30));

        $data = collect($page->items())
            ->map(function (GroupInteraction $log) {
                $account = AccountService::get($log->profile_id, true);

                if (! $account) {
                    return null;
                }

                $meta = is_array($log->metadata) ? $log->metadata : [];
                $target = isset($meta['profile_id']) ? AccountService::get($meta['profile_id'], true) : null;

                return [
                    'id' => (string) $log->id,
                    'type' => $log->type,
                    'account' => $account,
                    'target' => $target ?: null,
                    'role' => $meta['role'] ?? null,
                    'changed' => isset($meta['changed']) && is_array($meta['changed']) ? array_values($meta['changed']) : null,
                    'reason' => $meta['type'] ?? null,
                    'action' => $meta['action'] ?? null,
                    'created_at' => $log->created_at?->toAtomString(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    protected function managed($id, User $user): Group
    {
        $group = $this->joined($id, $user);

        abort_unless($this->canManage($group, $user), 403, 'Only group admins can do that.');

        return $group;
    }

    protected function member(Group $group, $profileId): GroupMember
    {
        abort_unless(is_numeric($profileId), 404, 'Record not found');

        $member = GroupMember::whereGroupId($group->id)->whereProfileId($profileId)->whereJoinRequest(false)->first();

        abort_unless($member, 404, 'Record not found');

        return $member;
    }

    protected function guardTarget(Group $group, User $user, GroupMember $member): void
    {
        abort_if((int) $member->profile_id === (int) $user->profile_id, 422, 'You cannot do that to yourself.');
        abort_if($member->role === 'founder', 403, 'The founder cannot be removed or restricted.');
        abort_if(
            $member->role === 'admin' && $this->role($group, $user) !== 'founder',
            403,
            'Only the founder can remove or restrict admins.'
        );
    }

    protected function memberPayload(GroupMember $member): array
    {
        return [
            'account' => AccountService::get($member->profile_id, true),
            'role' => $member->role,
            'date' => Carbon::parse($member->approved_at ?? $member->created_at)->toAtomString(),
        ];
    }

    protected function normalizeLimits($limits): array
    {
        $limits = is_array($limits) ? $limits : [];
        $out = [];

        foreach (self::LIMIT_KEYS as $key) {
            $value = $limits[$key] ?? true;
            $out[$key] = $value === true || $value === 1 || $value === '1' || $value === 'true';
        }

        return $out;
    }

    protected function approvePending(Group $group, User $user): int
    {
        $seats = GroupService::seatsLeft($group);
        $pending = GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(true)
            ->whereNull('rejected_at')
            ->orderBy('id')
            ->when($seats !== null, fn ($q) => $q->limit($seats))
            ->get();

        if ($pending->isEmpty()) {
            return 0;
        }

        foreach ($pending as $member) {
            MemberJoinApprovedPipeline::dispatchSync($member);
            GroupNotificationService::notify(
                (int) $member->profile_id,
                (int) $user->profile_id,
                'group:join:approved',
                (int) $group->id,
                Group::class
            );
            GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class, (int) $member->profile_id);
        }

        return $pending->count();
    }

    protected function storeImage(Group $group, UploadedFile $file, string $kind): array
    {
        $name = $kind.'_'.strtolower(Str::random(12)).'.'.$file->extension();
        $path = $file->storePubliclyAs('public/g/'.$group->id.'/meta', $name);

        return [
            'path' => $path,
            'url' => url(Storage::url($path)),
            'updated_at' => now()->toAtomString(),
        ];
    }

    protected function removeImage($meta): void
    {
        $path = is_array($meta) ? ($meta['path'] ?? null) : null;

        if ($path && str_starts_with($path, 'public/g/') && Storage::exists($path)) {
            Storage::delete($path);
        }
    }
}
