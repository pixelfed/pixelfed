<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Services\BookmarkService;
use App\Services\LikeService;
use App\Services\PlaceService;
use App\Services\ReblogService;
use App\Services\StatusService;
use App\Services\UserFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaceController extends Controller
{
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->json(self::present($this->place($id)));
    }

    public function statuses(Request $request, string $id): JsonResponse
    {
        $this->validate($request, [
            'cursor' => 'sometimes|nullable|integer|min:1',
            'limit' => 'sometimes|integer|min:1|max:40',
        ]);

        $place = $this->place($id);
        $pid = (int) $request->user()->profile_id;
        $limit = (int) $request->input('limit', 24);
        $cursor = $request->filled('cursor') ? (int) $request->input('cursor') : null;

        $hidden = array_flip(array_map('intval', array_merge(
            (array) UserFilterService::blocks($pid),
            (array) UserFilterService::mutes($pid),
        )));

        $ids = collect(PlaceService::getStatusesByPlaceId($place->id))
            ->map(fn ($row) => (int) (is_object($row) ? $row->id : $row))
            ->filter(fn (int $sid) => $cursor === null || $sid < $cursor)
            ->values();

        $data = [];
        $last = null;
        $consumed = 0;

        foreach ($ids as $sid) {
            $consumed++;
            $last = $sid;

            $status = StatusService::get($sid, false);

            if (! is_array($status) || empty($status['media_attachments']) || ! isset($status['account']['id'])) {
                continue;
            }

            if (isset($hidden[(int) $status['account']['id']])) {
                continue;
            }

            $status['favourited'] = (bool) LikeService::liked($pid, $status['id']);
            $status['reblogged'] = (bool) ReblogService::get($pid, $status['id']);
            $status['bookmarked'] = (bool) BookmarkService::get($pid, $status['id']);

            $data[] = $status;

            if (count($data) >= $limit) {
                break;
            }
        }

        return $this->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $last !== null && $consumed < $ids->count() ? (string) $last : null,
            ],
        ]);
    }

    /**
     * @return array{id: string, slug: string, name: string, state: string|null, country: string, country_code: string|null, url: string, lat: float|null, long: float|null}
     */
    public static function present(Place $place): array
    {
        return [
            'id' => (string) $place->id,
            'slug' => $place->slug,
            'name' => $place->name,
            'state' => $place->state,
            'country' => $place->country,
            'country_code' => $place->country_code,
            'url' => $place->url(),
            'lat' => $place->lat !== null ? (float) $place->lat : null,
            'long' => $place->long !== null ? (float) $place->long : null,
        ];
    }

    protected function place(string $id): Place
    {
        abort_unless(ctype_digit($id), 404);

        return Place::query()->findOrFail((int) $id);
    }

    protected function json(mixed $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
