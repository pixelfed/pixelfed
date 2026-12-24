<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\Status;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\CommunityPlaceService;
use App\Services\PlaceDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class PlacesController extends AdminApiController
{
    public const TABS = ['review', 'community', 'official', 'all', 'suggestions'];

    public const PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'places');

        $data = $request->validate([
            'tab' => ['sometimes', Rule::in(self::TABS)],
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $tab = $data['tab'] ?? 'review';
        $page = (int) ($data['page'] ?? 1);
        $q = trim((string) ($data['q'] ?? ''));

        if ($tab === 'suggestions') {
            $rows = PlaceSuggestion::query()
                ->where('status', PlaceSuggestion::OPEN)
                ->with('place')
                ->orderByDesc('id')
                ->offset(($page - 1) * self::PER_PAGE)
                ->limit(self::PER_PAGE + 1)
                ->get();

            return $this->json([
                'data' => $rows->take(self::PER_PAGE)->map(fn (PlaceSuggestion $s) => $this->suggestion($s))->values()->all(),
                'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'has_more' => $rows->count() > self::PER_PAGE],
                'counts' => $this->counts(),
            ]);
        }

        $places = $this->tabQuery($tab)
            ->when($q !== '', function (Builder $query) use ($q) {
                $key = PlaceDataService::searchName($q);
                $query->where(fn ($w) => $w->where('search_name', 'like', $key.'%')->when(ctype_digit($q), fn ($id) => $id->orWhere('id', (int) $q)));
            })
            ->when($tab === 'official' || $tab === 'all', fn ($query) => $query->orderByRaw('coalesce(population, 0) desc')->orderBy('id'), fn ($query) => $query->orderByDesc('id'))
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $places->count() > self::PER_PAGE;
        $places = $places->take(self::PER_PAGE);
        $posts = $this->postCounts($places->pluck('id'));

        return $this->json([
            'data' => $places->map(fn (Place $place) => $this->row($place, $posts, $tab === 'review'))->values()->all(),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'has_more' => $hasMore],
            'counts' => $this->counts(),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $this->staff($request, 'places');

        return $this->json($this->detail($this->find($id)));
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $place = $this->find($id);

        $data = $request->validate([
            'name' => 'sometimes|string|max:'.(CommunityPlaceService::NAME_MAX * 2),
            'country_code' => 'sometimes|string|size:2',
            'admin1_code' => 'sometimes|nullable|string|max:20',
            'lat' => 'sometimes|nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'sometimes|nullable|required_with:lat|numeric|between:-180,180',
        ]);

        $changes = [];

        if (array_key_exists('name', $data)) {
            $name = CommunityPlaceService::cleanName($data['name']);
            abort_if((bool) ($error = CommunityPlaceService::nameError($name)), 422, (string) $error);
            $changes['name'] = $name;
        }

        if (array_key_exists('country_code', $data)) {
            $country = strtoupper($data['country_code']);
            $region = $data['admin1_code'] ?? null;
            abort_if((bool) ($error = CommunityPlaceService::areaError($country, $region)), 422, (string) $error);
            $changes['country_code'] = $country;
            $changes['admin1_code'] = CommunityPlaceService::regions($country) === [] ? null : $region;
        }

        if (array_key_exists('lat', $data) || array_key_exists('lng', $data)) {
            $changes['lat'] = $data['lat'] ?? null;
            $changes['lng'] = $data['lng'] ?? null;
        }

        $before = $this->summary($place);
        $place = CommunityPlaceService::update($place, $changes);

        $this->audit($actor, 'place.update', 'place', (int) $place->id, ['before' => $before, 'after' => $this->summary($place)]);

        return $this->json($this->detail($place));
    }

    public function approve(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $place = $this->find($id);

        abort_unless($place->status === Place::PENDING, 422, 'Only places waiting for review can be approved.');

        CommunityPlaceService::approve($place, (int) $actor->profile_id);
        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'place.approve', 'place', (int) $place->id, $this->summary($place));

        return $this->json($this->detail($place->refresh()));
    }

    public function hide(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $place = $this->find($id);

        abort_unless($place->isCommunity(), 422, 'Official places cannot be hidden.');
        abort_if(in_array($place->status, [Place::HIDDEN, Place::MERGED], true), 422, 'This place is already gone.');

        $detached = CommunityPlaceService::hide($place, (int) $actor->profile_id);
        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'place.hide', 'place', (int) $place->id, $this->summary($place) + ['posts' => $detached]);

        return $this->json(['hidden' => true, 'id' => (string) $place->id, 'posts' => $detached]);
    }

    public function merge(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $place = $this->find($id);

        $data = $request->validate(['into' => 'required|integer|min:1']);

        abort_unless($place->isCommunity(), 422, 'Official places cannot be merged away.');
        abort_if(in_array($place->status, [Place::HIDDEN, Place::MERGED], true), 422, 'This place is already gone.');
        abort_if((int) $data['into'] === (int) $place->id, 422, 'Pick a different place.');

        $into = Place::query()->where('status', Place::APPROVED)->find((int) $data['into']);

        abort_unless((bool) $into, 422, 'Pick an approved place to merge into.');

        $moved = CommunityPlaceService::merge($place, $into, (int) $actor->profile_id);
        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'place.merge', 'place', (int) $place->id, $this->summary($place) + ['into' => (int) $into->id, 'posts' => $moved]);

        return $this->json(['merged' => true, 'id' => (string) $place->id, 'into' => $this->detail($into->refresh()), 'posts' => $moved]);
    }

    public function acceptSuggestion(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $suggestion = $this->findSuggestion($id);
        $place = $suggestion->place;

        abort_unless($place && ! in_array($place->status, [Place::HIDDEN, Place::MERGED], true), 422, 'This place is gone.');

        $changes = [];

        if ($suggestion->name) {
            $changes['name'] = $suggestion->name;
        }

        if ($suggestion->country_code) {
            abort_if((bool) ($error = CommunityPlaceService::areaError($suggestion->country_code, $suggestion->admin1_code)), 422, (string) $error);
            $changes['country_code'] = $suggestion->country_code;
            $changes['admin1_code'] = $suggestion->admin1_code;
        }

        $before = $this->summary($place);

        if ($changes !== []) {
            $place = CommunityPlaceService::update($place, $changes);
        }

        $suggestion->status = PlaceSuggestion::ACCEPTED;
        $suggestion->reviewed_by = $actor->profile_id;
        $suggestion->reviewed_at = now();
        $suggestion->save();

        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'place.suggestion_accept', 'place', (int) $place->id, ['before' => $before, 'after' => $this->summary($place), 'suggestion' => (int) $suggestion->id]);

        return $this->json(['accepted' => true, 'place' => $this->detail($place)]);
    }

    public function dismissSuggestion(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'places', true);
        $suggestion = $this->findSuggestion($id);

        $suggestion->status = PlaceSuggestion::DISMISSED;
        $suggestion->reviewed_by = $actor->profile_id;
        $suggestion->reviewed_at = now();
        $suggestion->save();

        AdminOverviewService::forgetCounts();
        $this->audit($actor, 'place.suggestion_dismiss', 'place', (int) $suggestion->place_id, ['suggestion' => (int) $suggestion->id]);

        return $this->json(['dismissed' => true, 'id' => (string) $suggestion->id]);
    }

    /**
     * @return Builder<Place>
     */
    protected function tabQuery(string $tab): Builder
    {
        $query = Place::query();

        return match ($tab) {
            'review' => $query->where('source', Place::COMMUNITY)->where('status', Place::PENDING),
            'community' => $query->where('source', Place::COMMUNITY)->where('status', Place::APPROVED),
            'official' => $query->where('source', Place::OFFICIAL),
            default => $query->where('status', Place::APPROVED),
        };
    }

    protected function counts(): array
    {
        return [
            'review' => Place::query()->where('source', Place::COMMUNITY)->where('status', Place::PENDING)->count(),
            'community' => Place::query()->where('source', Place::COMMUNITY)->where('status', Place::APPROVED)->count(),
            'suggestions' => PlaceSuggestion::query()->where('status', PlaceSuggestion::OPEN)->count(),
        ];
    }

    protected function postCounts(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        return Status::query()
            ->whereIn('place_id', $ids->all())
            ->groupBy('place_id')
            ->selectRaw('place_id, count(*) as total')
            ->pluck('total', 'place_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    protected function mini(Place $place): array
    {
        return [
            'id' => (string) $place->id,
            'name' => $place->name,
            'state' => $place->state,
            'country' => $place->country,
            'source' => $place->source,
            'status' => $place->status,
        ];
    }

    protected function row(Place $place, array $posts, bool $withMatch): array
    {
        $match = $withMatch ? CommunityPlaceService::lookalikes($place, 1)->first() : null;

        return $this->mini($place) + [
            'country_code' => $place->country_code,
            'admin1_code' => $place->admin1_code,
            'approximate' => (bool) $place->approximate,
            'lat' => $place->lat !== null ? (float) $place->lat : null,
            'lng' => $place->long !== null ? (float) $place->long : null,
            'url' => $place->url(),
            'created_by' => $place->created_by ? AdminPresenter::account((int) $place->created_by) : null,
            'posts' => $posts[$place->id] ?? 0,
            'created_at' => $place->created_at?->toIso8601String(),
            'looks_like' => $match ? $this->mini($match) : null,
        ];
    }

    protected function detail(Place $place): array
    {
        return $this->row($place, $this->postCounts(collect([$place->id])), true) + [
            'aliases' => array_values($place->aliases ?? []),
            'lookalikes' => CommunityPlaceService::lookalikes($place)->map(fn (Place $match) => $this->mini($match))->all(),
            'suggestions' => PlaceSuggestion::query()->where('place_id', $place->id)->where('status', PlaceSuggestion::OPEN)->count(),
            'reviewed_at' => $place->reviewed_at?->toIso8601String(),
        ];
    }

    protected function suggestion(PlaceSuggestion $suggestion): array
    {
        $country = $suggestion->country_code;

        return [
            'id' => (string) $suggestion->id,
            'place' => $suggestion->place ? $this->mini($suggestion->place) : null,
            'by' => AdminPresenter::account((int) $suggestion->profile_id),
            'name' => $suggestion->name,
            'country_code' => $country,
            'country' => $country ? PlaceDataService::countryName($country) : null,
            'admin1_code' => $suggestion->admin1_code,
            'state' => $country ? CommunityPlaceService::regionName($country, $suggestion->admin1_code) : null,
            'note' => $suggestion->note,
            'created_at' => $suggestion->created_at?->toIso8601String(),
        ];
    }

    protected function summary(Place $place): array
    {
        return [
            'name' => $place->name,
            'state' => $place->state,
            'country' => $place->country,
            'lat' => $place->lat !== null ? (float) $place->lat : null,
            'lng' => $place->long !== null ? (float) $place->long : null,
            'status' => $place->status,
        ];
    }

    protected function find($id): Place
    {
        abort_unless(is_numeric($id), 404);

        return Place::query()->findOrFail((int) $id);
    }

    protected function findSuggestion($id): PlaceSuggestion
    {
        abort_unless(is_numeric($id), 404);

        return PlaceSuggestion::query()->where('status', PlaceSuggestion::OPEN)->with('place')->findOrFail((int) $id);
    }
}
