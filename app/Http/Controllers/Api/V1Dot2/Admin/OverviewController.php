<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\StaffService;
use App\Services\ConfigCacheService;
use App\Util\Site\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class OverviewController extends AdminApiController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $areas = StaffService::areas($user);

        return $this->json(array_merge(
            ['counts' => AdminOverviewService::counts($areas)],
            AdminOverviewService::sections($areas),
        ));
    }

    public function registration(Request $request): JsonResponse
    {
        $user = $this->staff($request, 'settings', true);

        $this->validate($request, [
            'status' => 'required|string|in:open,filtered,closed',
        ]);

        $status = (string) $request->input('status');
        $before = AdminOverviewService::registration();

        if ($before !== $status) {
            ConfigCacheService::put('pixelfed.open_registration', $status === 'open');
            ConfigCacheService::put('instance.curated_registration.enabled', $status === 'filtered');

            Cache::forget('api:v1:instance-data-response-v1');
            Cache::forget('api:v2:instance-data-response-v2');
            Cache::forget(Config::CACHE_KEY);

            $this->audit($user, 'settings.registration', null, null, ['from' => $before, 'to' => $status]);
        }

        return $this->json(['registration' => $status]);
    }
}
