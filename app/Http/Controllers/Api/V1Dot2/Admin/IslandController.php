<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Services\Federation\FederationPolicy;
use App\Services\Federation\IslandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class IslandController extends AdminApiController
{
    public function show(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');

        return $this->json(IslandService::preview());
    }

    public function update(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');
        $actor = $this->staff($request, 'settings', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'seed' => 'sometimes|boolean',
        ]);

        $enabled = (bool) $data['enabled'];

        abort_if(IslandService::managed(), 422, 'Island mode is set by AP_ISLAND_MODE in the .env file on this server.');
        abort_if($enabled && ! FederationPolicy::federating(), 422, 'Turn on federation in Settings first.');

        $was = FederationPolicy::island();
        $seeded = $enabled && ($data['seed'] ?? false) ? IslandService::seed() : [];

        IslandService::set($enabled);
        Cache::forget(ServersController::STATS_KEY);

        if ($was !== $enabled || $seeded !== []) {
            $this->audit($actor, 'federation.island', null, null, [
                'enabled' => $enabled,
                'seeded' => count($seeded),
                'domains' => array_slice($seeded, 0, 50),
            ]);
        }

        return $this->json(IslandService::preview() + ['seeded' => count($seeded)]);
    }
}
