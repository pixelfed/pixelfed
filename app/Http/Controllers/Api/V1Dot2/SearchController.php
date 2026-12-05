<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Services\CollectionSearchService;
use App\Services\SearchApiV2Service;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public const array TYPES = ['accounts', 'hashtags', 'statuses', 'collections'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_if(! $user || ! $user->profile_id, 403);

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        $this->validate($request, [
            'q' => 'required|string|min:1|max:100',
            'type' => 'nullable|in:'.implode(',', self::TYPES),
            'resolve' => 'nullable',
            'limit' => 'nullable|integer|min:1|max:40',
            'offset' => 'nullable|integer|min:0|max:1000',
        ]);

        $res = array_fill_keys(self::TYPES, []);

        if (UserRoleService::denies($user, 'can-view-discover')) {
            return $this->respond($res);
        }

        $query = trim((string) $request->input('q'));
        $type = $request->input('type');
        $withCollections = $type === null || $type === 'collections';
        $isLink = (bool) preg_match('#^https?://#i', $query);

        if ($isLink) {
            $linked = CollectionSearchService::resolveLink($query, $user);

            if ($linked) {
                $res['collections'] = $withCollections ? [$linked] : [];

                return $this->respond($res);
            }
        }

        if ($type !== 'collections') {
            $base = SearchApiV2Service::query($request, false);

            foreach (['accounts', 'hashtags', 'statuses'] as $key) {
                $res[$key] = collect($base[$key] ?? [])->values()->all();
            }
        }

        if ($withCollections && $isLink) {
            $remote = $request->boolean('resolve') && $res['accounts'] === [] && $res['statuses'] === []
                ? CollectionSearchService::resolveRemoteLink($query, $user)
                : null;
            $res['collections'] = $remote ? [$remote] : [];
        } elseif ($withCollections) {
            $res['collections'] = CollectionSearchService::search(
                $query,
                (int) $user->profile_id,
                (int) $request->input('limit', 20),
                (int) $request->input('offset', 0)
            );
        }

        return $this->respond($res);
    }

    /**
     * @param  array<string, mixed>  $res
     */
    protected function respond(array $res): JsonResponse
    {
        return response()->json($res, 200, [], JSON_UNESCAPED_SLASHES);
    }
}
