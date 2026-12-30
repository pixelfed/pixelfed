<?php

namespace App\Http\Controllers\Api\V2Dot1;

use App\Http\Controllers\Api\V1Dot2\SearchController as BaseSearchController;
use App\Services\PlaceSearchService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends BaseSearchController
{
    public const array TYPES = ['accounts', 'hashtags', 'statuses', 'collections', 'groups', 'starter_kits', 'places'];

    public const int PLACES_LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        $res = $this->results($request, self::TYPES);
        $type = $request->input('type');
        $user = $request->user();
        $query = trim((string) $request->input('q'));

        if (
            ($type === null || $type === 'places')
            && $res['open'] === null
            && $res['not_allowed'] === null
            && ! UserRoleService::denies($user, 'can-view-discover')
        ) {
            $everything = $type === 'places';
            $res['places'] = PlaceSearchService::results(
                $query,
                (int) $user->profile_id,
                $everything,
                $everything ? (int) $request->input('limit', self::PLACES_LIMIT) : PlaceSearchService::MIXED_LIMIT,
                $everything ? (int) $request->input('offset', 0) : 0,
            );
        }

        return $this->respond($res);
    }
}
