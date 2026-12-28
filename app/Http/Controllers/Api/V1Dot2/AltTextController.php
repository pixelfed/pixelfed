<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Media\AltTextPolicy;
use App\Services\Media\AltTextService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AltTextController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        $data = $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|nullable|string|max:500',
        ]);

        $page = AltTextService::missing($user, (int) ($data['limit'] ?? AltTextService::PER_PAGE));

        return $this->json([
            'data' => $page->items(),
            'meta' => [...AltTextService::counts($user), 'next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->json(AltTextService::counts($this->viewer($request, 'read')));
    }

    public function squares(Request $request): JsonResponse
    {
        return $this->json(AltTextService::squares($this->viewer($request, 'read')));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        abort_if(UserRoleService::denies($user, 'can-post'), 403, 'Invalid permissions for this action');

        $data = $this->validate($request, [
            'description' => 'required|string|max:'.config_cache('pixelfed.max_altext_length'),
        ]);

        $media = AltTextService::find($user, (int) $id);
        $caption = trim($data['description']);

        abort_unless(AltTextPolicy::described($caption), 422, 'Write something about this photo first.');

        AccountService::setLastActive($user->id);
        AltTextService::describe($media, $caption);

        return $this->json(['id' => (string) $media->id, 'description' => $media->caption, ...AltTextService::counts($user)]);
    }

    private function viewer(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
