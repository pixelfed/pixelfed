<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementResponse;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementsController extends Controller
{
    public function next(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $announcement = AnnouncementService::next($user);

        return response()->json(['announcement' => $announcement ? AnnouncementService::present($announcement) : null]);
    }

    public function respond(Request $request, int $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'button' => 'required|integer|min:0|max:'.(AnnouncementService::MAX_BUTTONS - 1),
        ]);

        $announcement = Announcement::query()->find($id);
        abort_unless($announcement !== null, 404);

        $index = (int) $request->input('button');
        abort_unless(isset($announcement->buttons[$index]), 422, 'That button does not exist.');

        $result = AnnouncementService::respond($user, $announcement, $index);

        if ($result === null) {
            $answered = AnnouncementResponse::query()
                ->where('announcement_id', $announcement->id)
                ->where('user_id', $user->id)
                ->exists();

            abort($answered ? 409 : 404);
        }

        return response()->json($result);
    }

    private function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }
}
