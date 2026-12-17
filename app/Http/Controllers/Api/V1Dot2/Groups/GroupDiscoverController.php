<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupDiscoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupDiscoverController extends GroupsApiController
{
    public function topics(Request $request): JsonResponse
    {
        $this->optionalViewer($request);

        return $this->respond(GroupDiscoverService::topics(), null);
    }

    public function growing(Request $request): JsonResponse
    {
        $user = $this->optionalViewer($request);
        $this->validatePage($request, [
            'scope' => 'sometimes|in:'.implode(',', GroupDiscoverService::SCOPES),
            'by' => 'sometimes|in:'.implode(',', GroupDiscoverService::RANKINGS),
            'include_joined' => 'sometimes|boolean',
        ]);

        $pid = $user ? (int) $user->profile_id : null;
        $limit = $this->limit($request, 20);
        $page = max(1, (int) $request->input('cursor', 1));
        $skip = array_flip(GroupDiscoverService::excluded($pid, ! $request->boolean('include_joined')));

        $rows = collect(GroupDiscoverService::weekly((string) $request->input('scope', 'here'), (string) $request->input('by', 'posts')))
            ->reject(fn (array $row) => isset($skip[$row['id']]))
            ->values();

        $chunk = $rows->forPage($page, $limit)->keyBy('id');

        $groups = collect(GroupApiService::groups($chunk->keys(), $pid))
            ->map(fn (array $group) => [
                ...$group,
                'stats' => [
                    'posts' => (int) ($chunk[(int) $group['id']]['posts'] ?? 0),
                    'members' => (int) ($chunk[(int) $group['id']]['members'] ?? 0),
                ],
            ])
            ->all();

        return $this->respond($groups, $rows->count() > $page * $limit ? (string) ($page + 1) : null);
    }

    public function hide(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->findGroup($id);

        GroupDiscoverService::hide((int) $user->profile_id, (int) $group->id);

        return response()->json(['id' => (string) $group->id, 'hidden' => true]);
    }

    public function unhide(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        abort_unless(is_numeric($id), 404, 'Record not found');

        GroupDiscoverService::unhide((int) $user->profile_id, (int) $id);

        return response()->json(['id' => (string) $id, 'hidden' => false]);
    }
}
