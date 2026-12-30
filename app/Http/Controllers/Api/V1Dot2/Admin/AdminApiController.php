<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Admin\StaffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class AdminApiController extends Controller
{
    public const DENIED = 'You do not have access to this part of the admin.';

    protected function staff(Request $request, ?string $area = null, bool $write = false): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        $scope = $write ? 'admin:write' : 'admin:read';

        abort_if(! $user->token() || ! $user->tokenCan($scope), 403, 'Missing required scope: '.$scope);

        abort_unless($area ? StaffService::can($user, $area) : StaffService::isStaff($user), 403, self::DENIED);

        return $user;
    }

    /**
     * @param  list<string>  $areas
     */
    protected function staffAny(Request $request, array $areas, bool $write = false): User
    {
        $user = $this->staff($request, null, $write);

        foreach ($areas as $area) {
            if (StaffService::can($user, $area)) {
                return $user;
            }
        }

        abort(403, self::DENIED);
    }

    /**
     * @return array{0: Profile, 1: User}
     */
    protected function localAccount($id): array
    {
        abort_unless(is_numeric($id), 404);

        $user = User::query()->findOrFail((int) $id);
        $profile = $user->profile_id ? Profile::query()->find($user->profile_id) : null;

        abort_unless($profile, 404);

        return [$profile, $user];
    }

    protected function remoteAccount($id): Profile
    {
        abort_unless(is_numeric($id), 404);

        $profile = Profile::query()->findOrFail((int) $id);

        abort_if($profile->domain === null || $profile->private_key !== null, 404);
        abort_if($profile->status === 'delete', 404);

        return $profile;
    }

    protected function audit(User $actor, string $action, ?string $targetType = null, ?int $targetId = null, array $meta = []): void
    {
        AuditService::log($actor, $action, $targetType, $targetId, $meta);
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
