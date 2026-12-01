<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Jobs\GroupsPipeline\MemberJoinApprovedPipeline;
use App\Jobs\GroupsPipeline\MemberJoinRejectedPipeline;
use App\Models\GroupMember;
use App\Services\AccountService;
use App\Services\Groups\GroupApiService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GroupMembersController extends GroupsApiController
{
    public function index(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->readable($id, $user);

        $this->validatePage($request, [
            'role' => 'sometimes|in:all,staff',
        ]);

        $staff = $request->input('role') === 'staff';

        $page = GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(false)
            ->when($staff, fn ($q) => $q->whereIn('role', GroupApiService::MODERATOR_ROLES))
            ->orderBy('id')
            ->cursorPaginate($this->limit($request, $staff ? 40 : 30));

        $data = collect($page->items())
            ->map(fn (GroupMember $member) => $this->member($member, $member->approved_at ?? $member->created_at))
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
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

        if ($approve) {
            MemberJoinApprovedPipeline::dispatchSync($member);
        } else {
            MemberJoinRejectedPipeline::dispatchSync($member);
        }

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
