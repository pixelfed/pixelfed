<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\MemberJoinApprovedPipeline;
use App\Jobs\GroupsPipeline\MemberJoinRejectedPipeline;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\Groups\GroupStaffService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GroupMembersController extends GroupsApiController
{
    public function index(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $this->readableBy($id, $user);

        abort_unless($this->canSeeMembers($group, $user), 403, $user ? 'The admins keep the member list private.' : 'Log in to see who is in this group.');

        $this->validatePage($request, [
            'role' => 'sometimes|in:all,staff,admin,moderator',
            'q' => 'sometimes|nullable|string|max:60',
        ]);

        $role = $request->input('role', 'all');
        $roles = match ($role) {
            'staff' => GroupApiService::MODERATOR_ROLES,
            'admin' => GroupApiService::ADMIN_ROLES,
            'moderator' => ['moderator'],
            default => null,
        };
        $q = ltrim(trim((string) $request->input('q', '')), '@');

        $page = GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(false)
            ->when($roles, fn ($query) => $query->whereIn('role', $roles))
            ->when($q !== '', fn ($query) => $query->whereIn(
                'profile_id',
                Profile::select('id')->where('username', 'like', str_replace(['%', '_'], ['\%', '\_'], $q).'%')
            ))
            ->orderBy('id')
            ->cursorPaginate($this->limit($request, $roles ? 40 : 30));

        $data = collect($page->items())
            ->map(fn (GroupMember $member) => $this->member($member, $member->approved_at ?? $member->created_at))
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    public function staff(Request $request, $id): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $group = $user ? $this->viewable($id, $user) : $this->findGroup($id);

        abort_if(! $user && GroupApiService::signedInOnly($group), 403, 'Log in to see this group.');

        return response()->json(['data' => GroupStaffService::get($group)]);
    }

    public function requests(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->joined($id, $user);

        abort_unless($this->canManage($group, $user), 403, 'Only group admins can review requests.');

        $this->validatePage($request);

        $page = GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(true)
            ->whereNull('rejected_at')
            ->orderBy('id')
            ->cursorPaginate($this->limit($request, 30));

        $data = collect($page->items())
            ->map(fn (GroupMember $member) => $this->member($member, $member->created_at))
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    public function handleRequest(Request $request, $id, $profileId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);

        abort_unless($this->canManage($group, $user), 403, 'Only group admins can review requests.');

        $this->validate($request, [
            'action' => 'required|in:approve,reject',
        ]);

        $member = GroupMember::whereGroupId($group->id)
            ->whereProfileId($profileId)
            ->whereJoinRequest(true)
            ->whereNull('rejected_at')
            ->first();

        abort_unless($member, 404, 'Record not found');

        $approve = $request->input('action') === 'approve';

        abort_if($approve && GroupService::isFull($group), 422, 'This group has reached the member limit on this server.');
        abort_if(
            $approve && $group->is_private && ! $member->local_profile && ! $this->keepsPrivate((int) $member->profile_id),
            422,
            "Their server can't keep posts private, so they can't join a private group."
        );

        if ($approve) {
            MemberJoinApprovedPipeline::dispatchSync($member);
            GroupNotificationService::notify(
                (int) $member->profile_id,
                (int) $user->profile_id,
                'group:join:approved',
                (int) $group->id,
                Group::class
            );
        } else {
            MemberJoinRejectedPipeline::dispatchSync($member);
        }

        GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class, (int) $member->profile_id);

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $member->profile_id);
        GroupService::log(
            $group->id,
            (int) $user->profile_id,
            $approve ? 'group:join:approved' : 'group:join:rejected',
            ['profile_id' => (string) $member->profile_id],
            GroupMember::class,
            $member->id
        );

        return response()->json([
            'profile_id' => (string) $member->profile_id,
            'status' => $approve ? 'approved' : 'rejected',
        ]);
    }

    protected function keepsPrivate(int $profileId): bool
    {
        $profile = Profile::query()->find($profileId);

        return $profile !== null && GroupPrivacyService::keepsPrivate($profile->domain);
    }

    protected function member(GroupMember $member, $date): ?array
    {
        $account = AccountService::get($member->profile_id, true);

        if (! $account) {
            return null;
        }

        return [
            'account' => $account,
            'role' => $member->join_request ? null : $member->role,
            'date' => $date ? Carbon::parse($date)->toAtomString() : null,
        ];
    }
}
