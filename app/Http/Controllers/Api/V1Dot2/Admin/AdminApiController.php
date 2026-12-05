<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Http\Controllers\Controller;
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

    protected function audit(User $actor, string $action, ?string $targetType = null, ?int $targetId = null, array $meta = []): void
    {
        AuditService::log($actor, $action, $targetType, $targetId, $meta);
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
