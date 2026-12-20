<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Services\BookmarkService;
use App\Services\CommunityPlaceService;
use App\Services\LikeService;
use App\Services\PlaceDataService;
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
        $place = $this->place($id);

        if ($place->status === Place::MERGED && $place->merged_into) {
            $target = Place::query()->where('status', Place::APPROVED)->find($place->merged_into);

            abort_unless($target, 404);

            return $this->json(['merged_into' => self::present($target)]);
        }

        return $this->json(self::present($place));
    }

    public function countries(Request $request): JsonResponse
    {
        return $this->json(CommunityPlaceService::countries());
    }

    public function regions(Request $request, string $code): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z]{2}$/', $code) === 1 && CommunityPlaceService::hasCountry($code), 404);

        return $this->json(CommunityPlaceService::regions($code));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:'.(CommunityPlaceService::NAME_MAX * 2),
            'country_code' => 'required|string|size:2',
            'admin1_code' => 'nullable|string|max:20',
            'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
        ]);

        $pid = (int) $request->user()->profile_id;
        $name = CommunityPlaceService::cleanName($data['name']);
        $country = strtoupper($data['country_code']);
        $region = $data['admin1_code'] ?? null;

        if ($error = CommunityPlaceService::nameError($name) ?? CommunityPlaceService::areaError($country, $region)) {
            return $this->json(['message' => $error], 422);
        }

        if (CommunityPlaceService::regions($country) === []) {
            $region = null;
        }

        $existing = CommunityPlaceService::match($name, $country, $region);

        if ($existing && $existing->status === Place::MERGED && $existing->merged_into) {
            $existing = Place::query()->where('status', Place::APPROVED)->find($existing->merged_into) ?? $existing;
        }

        if ($existing && $existing->status === Place::HIDDEN) {
            return $this->json(['message' => 'Moderators removed a place with this name. Pick another place or check the name.'], 422);
        }

        if ($existing && in_array($existing->status, [Place::APPROVED, Place::PENDING], true)) {
            return $this->json(['error' => 'exists', 'message' => "{$existing->name} is already a place.", 'place' => PlaceService::present($existing)], 409);
        }

        if (CommunityPlaceService::pendingCount($pid) >= CommunityPlaceService::PENDING_LIMIT) {
            return $this->json(['message' => 'You have '.CommunityPlaceService::PENDING_LIMIT.' places waiting for review. Add more once a moderator checks them.'], 429);
        }

        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;

        if ($lat !== null && $lng !== null && ! CommunityPlaceService::insideCountry($lat, $lng, $country)) {
            return $this->json(['message' => 'That location is not in '.PlaceDataService::countryName($country).'.'], 422);
        }

        $place = CommunityPlaceService::create($pid, $name, $country, $region, $lat, $lng);

        return response()->json(PlaceService::present($place), 201, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function suggest(Request $request, string $id): JsonResponse
    {
        $place = $this->place($id);

        abort_if(in_array($place->status, [Place::HIDDEN, Place::MERGED], true), 404);

        $data = $this->validate($request, [
            'name' => 'nullable|string|max:'.(CommunityPlaceService::NAME_MAX * 2),
            'country_code' => 'nullable|string|size:2',
            'admin1_code' => 'nullable|string|max:20',
            'note' => 'nullable|string|max:'.CommunityPlaceService::NOTE_MAX,
        ]);

        $name = isset($data['name']) ? CommunityPlaceService::cleanName($data['name']) : '';
        $name = $name !== '' && $name !== $place->name ? $name : null;
        $country = isset($data['country_code']) ? strtoupper($data['country_code']) : null;
        $region = $data['admin1_code'] ?? null;
        $areaChanged = $country !== null && ($country !== $place->country_code || (string) $region !== (string) $place->admin1_code);
        $note = isset($data['note']) ? trim(strip_tags($data['note'])) : '';

        if ($name !== null && ($error = CommunityPlaceService::nameError($name))) {
            return $this->json(['message' => $error], 422);
        }

        if ($areaChanged && ($error = CommunityPlaceService::areaError($country, $region))) {
            return $this->json(['message' => $error], 422);
        }

        if ($name === null && ! $areaChanged && $note === '') {
            return $this->json(['message' => 'Change something or add a note for moderators.'], 422);
        }

        CommunityPlaceService::suggest($place, (int) $request->user()->profile_id, [
            'name' => $name,
            'country_code' => $areaChanged ? $country : null,
            'admin1_code' => $areaChanged ? $region : null,
            'note' => $note !== '' ? $note : null,
        ]);

        return response()->json(['suggested' => true], 201);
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
     * @return array{id: string, slug: string, name: string, state: string|null, country: string, country_code: string|null, admin1_code: string|null, url: string, lat: float|null, long: float|null, community: bool, pending: bool, approximate: bool}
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
            'admin1_code' => $place->admin1_code,
            'url' => $place->url(),
            'lat' => $place->lat !== null ? (float) $place->lat : null,
            'long' => $place->long !== null ? (float) $place->long : null,
            'community' => $place->isCommunity(),
            'pending' => $place->status === Place::PENDING,
            'approximate' => (bool) $place->approximate,
        ];
    }

    protected function place(string $id): Place
    {
        abort_unless(ctype_digit($id), 404);

        $place = Place::query()->findOrFail((int) $id);

        abort_if($place->status === Place::HIDDEN, 404);

        return $place;
    }

    protected function json(mixed $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
