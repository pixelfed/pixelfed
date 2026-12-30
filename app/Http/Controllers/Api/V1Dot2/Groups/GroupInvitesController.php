<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\MemberJoinApprovedPipeline;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupInvitesController extends GroupsApiController
{
    const PER_REQUEST = 20;

    const PENDING_LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request);
        $pid = (int) $user->profile_id;

        $page = GroupInvitation::whereToProfileId($pid)
            ->join('groups', 'groups.id', '=', 'group_invitations.group_id')
            ->whereNull('groups.status')
            ->whereNull('groups.deleted_at')
            ->whereNotIn(
                'group_invitations.group_id',
                GroupMember::select('group_id')->whereProfileId($pid)->whereJoinRequest(false)
            )
            ->select('group_invitations.*')
            ->orderByDesc('group_invitations.id')
            ->cursorPaginate($this->limit($request, 20));

        $data = collect($page->items())
            ->map(function (GroupInvitation $invite) use ($pid) {
                if (GroupService::isBlocked($invite->group_id, $pid)) {
                    return null;
                }

                $group = GroupApiService::group($invite->group_id, $pid);
                $inviter = AccountService::get($invite->from_profile_id, true);

                if (! $group || ! $inviter || ($group['self']['is_member'] ?? false)) {
                    return null;
                }

                return [
                    'id' => (string) $invite->id,
                    'group' => $group,
                    'account' => $inviter,
                    'created_at' => $invite->created_at?->toAtomString(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    public function candidates(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->joined($id, $user);
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'q' => 'sometimes|nullable|string|max:60',
        ]);

        $q = ltrim(trim((string) $request->input('q', '')), '@');

        $profiles = Profile::join('followers', 'profiles.id', '=', 'followers.profile_id')
            ->where('followers.following_id', $pid)
            ->whereNull('profiles.domain')
            ->whereNull('profiles.status')
            ->when($q !== '', fn ($query) => $query->where('profiles.username', 'like', str_replace(['%', '_'], ['\%', '\_'], $q).'%'))
            ->orderByDesc('followers.id')
            ->limit(20)
            ->pluck('profiles.id');

        if ($profiles->isEmpty()) {
            return response()->json([]);
        }

        $members = GroupMember::whereGroupId($group->id)->whereIn('profile_id', $profiles->all())->get()->keyBy('profile_id');
        $invited = GroupInvitation::whereGroupId($group->id)->whereIn('to_profile_id', $profiles->all())->pluck('to_profile_id')->all();

        $data = $profiles
            ->reject(fn ($profileId) => GroupService::isBlocked($group->id, $profileId))
            ->map(function ($profileId) use ($members, $invited) {
                $account = AccountService::get($profileId, true);

                if (! $account) {
                    return null;
                }

                $member = $members->get($profileId);
                $status = 'available';

                if ($member && ! $member->join_request) {
                    $status = 'member';
                } elseif ($member) {
                    $status = 'requested';
                } elseif (in_array($profileId, $invited)) {
                    $status = 'invited';
                }

                return ['account' => $account, 'status' => $status];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json($data);
    }

    public function store(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);
        $pid = (int) $user->profile_id;

        abort_unless($group->local, 422, 'Invites only work for groups on this server.');

        $this->validate($request, [
            'profile_ids' => 'required|array|min:1|max:'.self::PER_REQUEST,
            'profile_ids.*' => 'required|integer|min:1',
        ]);

        $pending = GroupInvitation::whereGroupId($group->id)->whereFromProfileId($pid)->count();
        $ids = collect($request->input('profile_ids'))
            ->map(fn ($value) => (int) $value)
            ->reject(fn ($value) => $value === $pid)
            ->unique()
            ->values();

        abort_if($pending + $ids->count() > self::PENDING_LIMIT, 422, 'You have too many pending invites for this group.');

        $followers = Profile::join('followers', 'profiles.id', '=', 'followers.profile_id')
            ->where('followers.following_id', $pid)
            ->whereNull('profiles.domain')
            ->whereNull('profiles.status')
            ->whereIn('profiles.id', $ids->all())
            ->pluck('profiles.id')
            ->map(fn ($value) => (int) $value);

        $taken = GroupMember::whereGroupId($group->id)->whereIn('profile_id', $followers->all())->pluck('profile_id')
            ->merge(GroupInvitation::whereGroupId($group->id)->whereIn('to_profile_id', $followers->all())->pluck('to_profile_id'))
            ->map(fn ($value) => (int) $value)
            ->all();

        $sent = 0;

        foreach ($followers as $profileId) {
            if (in_array($profileId, $taken, true) || GroupService::isBlocked($group->id, $profileId)) {
                continue;
            }

            $invite = new GroupInvitation;
            $invite->group_id = $group->id;
            $invite->from_profile_id = $pid;
            $invite->to_profile_id = $profileId;
            $invite->role = $this->role($group, $user);
            $invite->to_local = true;
            $invite->from_local = true;
            $invite->save();

            GroupNotificationService::notify($profileId, $pid, 'group:invite', (int) $group->id, Group::class);
            $sent++;
        }

        if ($sent) {
            GroupService::log($group->id, $pid, 'group:invite:sent', ['count' => $sent]);
        }

        return response()->json(['sent' => $sent, 'skipped' => $ids->count() - $sent]);
    }

    public function accept(Request $request, $inviteId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $pid = (int) $user->profile_id;
        $invite = $this->invite($inviteId, $pid);
        $group = $this->viewable($invite->group_id, $user);

        $member = GroupMember::whereGroupId($group->id)->whereProfileId($pid)->first();
        $trusted = in_array($invite->role, GroupApiService::MODERATOR_ROLES, true)
            && GroupMember::whereGroupId($group->id)
                ->whereProfileId($invite->from_profile_id)
                ->whereJoinRequest(false)
                ->whereIn('role', GroupApiService::MODERATOR_ROLES)
                ->exists();

        $approves = ($member && $member->join_request && ($trusted || ! $group->is_private))
            || (! $member && ! ($group->is_private && ! $trusted));

        abort_if($approves && GroupService::isFull($group), 422, 'This group has reached the member limit on this server.');

        if ($member && $member->join_request && ($trusted || ! $group->is_private)) {
            MemberJoinApprovedPipeline::dispatchSync($member);
        } elseif (! $member) {
            $member = new GroupMember;
            $member->group_id = $group->id;
            $member->profile_id = $pid;
            $member->role = 'member';
            $member->local_group = true;
            $member->local_profile = true;
            $member->join_request = $group->is_private && ! $trusted;
            $member->approved_at = $member->join_request ? null : now();
            $member->save();

            if ($member->join_request) {
                GroupNotificationService::notifyAdmins($group, $pid, 'group:join:request');
            }
        }

        $this->clear($invite, $pid);

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $pid);

        if (! $member->join_request) {
            GroupNotificationService::inviteAccepted($invite, $pid);
        }

        GroupService::log(
            $group->id,
            $pid,
            $member->join_request ? 'group:join:request' : 'group:invite:accepted',
            ['profile_id' => (string) $invite->from_profile_id],
            GroupMember::class,
            $member->id
        );

        return response()->json(GroupApiService::group($group->id, $pid));
    }

    public function decline(Request $request, $inviteId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $pid = (int) $user->profile_id;
        $invite = $this->invite($inviteId, $pid);

        $this->clear($invite, $pid);

        return response()->json(['id' => (string) $invite->id, 'declined' => true]);
    }

    protected function invite($inviteId, int $pid): GroupInvitation
    {
        abort_unless(is_numeric($inviteId), 404, 'Record not found');

        $invite = GroupInvitation::whereToProfileId($pid)->find($inviteId);

        abort_unless($invite, 404, 'Record not found');

        return $invite;
    }

    protected function clear(GroupInvitation $invite, int $pid): void
    {
        GroupInvitation::whereGroupId($invite->group_id)->whereToProfileId($pid)->delete();
        GroupNotificationService::forget('group:invite', (int) $invite->group_id, Group::class, null, $pid);
    }
}
