<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UnreadCountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CountsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(UnreadCountService::all($this->viewer($request)));
    }

    public function notifications(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:'.UnreadCountService::MAX_LIMIT,
        ]);

        $limit = (int) $request->input('limit', UnreadCountService::DEFAULT_LIMIT);

        return response()->json([
            'count' => UnreadCountService::notifications((int) $user->profile_id, $limit, $request->has('_pe')),
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'last_read_id' => 'sometimes|integer|min:0',
        ]);

        $marker = UnreadCountService::markNotificationsRead(
            (int) $user->profile_id,
            $request->filled('last_read_id') ? (int) $request->input('last_read_id') : null
        );

        return response()->json(array_merge(UnreadCountService::all($user), ['marker' => $marker]));
    }

    protected function viewer(Request $request, string $scope = 'read'): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }
}
