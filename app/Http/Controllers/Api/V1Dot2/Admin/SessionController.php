<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\StaffRole;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\StaffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends AdminApiController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $areas = StaffService::areas($user);

        $roles = $user->is_admin ? [] : $user->staffRoles()
            ->orderBy('name')
            ->get()
            ->map(fn (StaffRole $role) => ['id' => (string) $role->id, 'name' => $role->name])
            ->values()
            ->all();

        return $this->json([
            'is_admin' => (bool) $user->is_admin,
            'areas' => $areas,
            'roles' => $roles,
            'counts' => AdminOverviewService::counts($areas),
            'links' => [
                'horizon' => '/'.trim((string) config('horizon.path', 'horizon'), '/'),
                'pulse' => '/'.trim((string) config('pulse.path', 'admin/pulse'), '/'),
            ],
        ]);
    }

    public function counts(Request $request): JsonResponse
    {
        $user = $this->staff($request);

        return $this->json(AdminOverviewService::counts(StaffService::areas($user)));
    }
}
