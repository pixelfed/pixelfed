<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupNotificationsController extends GroupsApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request);

        $page = GroupNotificationService::query((int) $user->profile_id)
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 20));

        return $this->respond(GroupNotificationService::present($page->items()), $this->cursor($page));
    }

    public function read(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $updated = GroupNotificationService::query((int) $user->profile_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['updated' => $updated]);
    }

    public function counts(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $pid = (int) $user->profile_id;

        return response()->json([
            'notifications' => GroupNotificationService::query($pid)
                ->whereNull('read_at')
                ->where('action', '!=', 'group:invite')
                ->count(),
            'invites' => GroupInvitation::whereToProfileId($pid)
                ->join('groups', 'groups.id', '=', 'group_invitations.group_id')
                ->whereNull('groups.status')
                ->whereNull('groups.deleted_at')
                ->whereNotIn(
                    'group_invitations.group_id',
                    GroupMember::select('group_id')->whereProfileId($pid)->whereJoinRequest(false)
                )
                ->count(),
        ]);
    }
}
