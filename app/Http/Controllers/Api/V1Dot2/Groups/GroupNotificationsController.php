<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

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

        return response()->json(GroupNotificationService::counts((int) $user->profile_id));
    }
}
