<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RecentHashtagsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComposeHashtagsController extends Controller
{
    /**
     * Hashtags from your latest posts, for the composer's Recent tags list.
     */
    public function recent(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json(['data' => RecentHashtagsService::forProfile((int) $user->profile_id)]);
    }

    protected function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
