<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StatusEditController;
use App\Http\Requests\Status\UpdateStatusRequest;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StatusesController extends Controller
{
    private const MAX_DEPTH = 25;

    public function update(UpdateStatusRequest $request, string $id): mixed
    {
        abort_if($request->user()->token() && ! $request->user()->tokenCan('write'), 403, 'Missing required scope: write');

        return app(StatusEditController::class)->store($request, $id);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan('write')) {
            abort(403, 'Missing required scope: write');
        }

        $status = Status::whereNull('reblog_of_id')->find($id);

        abort_if(! $status, 404);

        $profileId = (int) $user->profile_id;
        $own = (int) $status->profile_id === $profileId;

        abort_unless($own || $this->ownsThread($status, $profileId), 403);

        AccountService::setLastActive($user->id);
        Cache::forget('_api:statuses:recent_9:'.$status->profile_id);
        Cache::forget('profile:status_count:'.$status->profile_id);
        Cache::forget('profile:embed:'.$status->profile_id);
        ModerationService::deleteStatus($status);

        return response()->json(['id' => (string) $status->id]);
    }

    private function ownsThread(Status $status, int $profileId): bool
    {
        $parentId = $status->in_reply_to_id;

        for ($depth = 0; $parentId && $depth < self::MAX_DEPTH; $depth++) {
            $parent = Status::select(['id', 'profile_id', 'in_reply_to_id'])->find($parentId);

            if (! $parent) {
                return false;
            }

            if (! $parent->in_reply_to_id) {
                return (int) $parent->profile_id === $profileId;
            }

            $parentId = $parent->in_reply_to_id;
        }

        return false;
    }
}
