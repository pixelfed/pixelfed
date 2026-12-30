<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\StarterKitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StarterKitsController extends Controller
{
    public const int DEFAULT_LIMIT = 40;

    public const int MAX_LIMIT = 100;

    public function accountIndex(Request $request, $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1',
            'offset' => 'sometimes|integer|min:0',
        ]);

        $owner = Profile::query()->whereNull('status')->find((int) $id);

        if (! $owner || ! AccountService::get($owner->id, true)) {
            return $this->error('Record not found', 404);
        }

        $viewerId = $viewer ? (int) $viewer->profile_id : null;

        if (! StarterKitService::enabled() || $owner->domain !== null || ($viewerId && $viewerId !== (int) $owner->id && CollectionService::blocks((int) $owner->id, $viewerId))) {
            return $this->json(['collections' => []]);
        }

        $limit = min((int) $request->input('limit', self::DEFAULT_LIMIT), self::MAX_LIMIT);
        $offset = (int) $request->input('offset', 0);

        $query = StarterKit::query()->with('profile')->where('profile_id', $owner->id);

        if ($viewerId !== (int) $owner->id) {
            $query->where('discoverable', true)->whereNull('hidden_at');
        }

        $total = (clone $query)->count();
        $kits = $query->orderByDesc('created_at')->orderByDesc('id')->skip($offset)->take($limit)->get();

        return $this->json(
            ['collections' => $kits->map(fn (StarterKit $kit) => StarterKitService::toMastodon($kit, $viewerId))->values()->all()],
            200,
            $this->links('/api/v1/accounts/'.$owner->id.'/collections', $offset, $limit, $total)
        );
    }

    public function inCollections(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1',
            'offset' => 'sometimes|integer|min:0',
        ]);

        if ((int) $id !== (int) $user->profile_id) {
            return $this->error('This action is not allowed', 403);
        }

        $limit = min((int) $request->input('limit', self::DEFAULT_LIMIT), self::MAX_LIMIT);
        $offset = (int) $request->input('offset', 0);

        $query = StarterKit::query()
            ->with('profile')
            ->when(! StarterKitService::enabled(), fn ($q) => $q->whereRaw('1 = 0'))
            ->whereNull('uri')
            ->whereIn('id', StarterKitItem::query()
                ->where('profile_id', $user->profile_id)
                ->where('state', StarterKitItem::STATE_ACCEPTED)
                ->select('starter_kit_id'));

        $total = (clone $query)->count();
        $kits = $query->orderByDesc('id')->skip($offset)->take($limit)->get()
            ->filter(fn (StarterKit $kit) => StarterKitService::canView($kit, (int) $user->profile_id));

        return $this->json(
            ['collections' => $kits->map(fn (StarterKit $kit) => StarterKitService::toMastodon($kit, (int) $user->profile_id))->values()->all()],
            200,
            $this->links('/api/v1/accounts/'.$user->profile_id.'/in_collections', $offset, $limit, $total)
        );
    }

    public function show(Request $request, $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $kit = StarterKitService::find($id);

        if (! $kit || ! StarterKitService::canView($kit, $viewerId)) {
            return $this->error('Record not found', 404);
        }

        return $this->json(StarterKitService::withAccounts($kit, $viewerId));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $this->validate($request, [
            'name' => 'required|string|max:'.StarterKitService::NAME_LIMIT,
            'description' => 'nullable|string|max:'.StarterKitService::DESCRIPTION_LIMIT,
            'language' => 'nullable|string|max:8',
            'sensitive' => 'sometimes|boolean',
            'discoverable' => 'sometimes|boolean',
            'tag_name' => 'nullable|string|max:101',
            'layout' => ['sometimes', 'string', Rule::in(StarterKit::LAYOUTS)],
            'account_ids' => 'sometimes|array|max:'.StarterKitService::ITEMS_CEILING,
            'account_ids.*' => 'required|numeric',
        ]);

        $kit = StarterKitService::create(
            $user->profile,
            $request->only(['name', 'description', 'language', 'sensitive', 'discoverable', 'tag_name', 'layout']),
            array_values((array) $request->input('account_ids', []))
        );

        return $this->json(['collection' => StarterKitService::toMastodon($kit, (int) $user->profile_id)]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $kit = $this->owned($id, $user);

        $this->validate($request, [
            'name' => 'sometimes|required|string|max:'.StarterKitService::NAME_LIMIT,
            'description' => 'nullable|string|max:'.StarterKitService::DESCRIPTION_LIMIT,
            'language' => 'nullable|string|max:8',
            'sensitive' => 'sometimes|boolean',
            'discoverable' => 'sometimes|boolean',
            'tag_name' => 'nullable|string|max:101',
            'layout' => ['sometimes', 'string', Rule::in(StarterKit::LAYOUTS)],
        ]);

        $kit = StarterKitService::update(
            $kit,
            $request->only(['name', 'description', 'language', 'sensitive', 'discoverable', 'tag_name', 'layout'])
        );

        return $this->json(['collection' => StarterKitService::toMastodon($kit, (int) $user->profile_id)]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $kit = $this->owned($id, $user);

        StarterKitService::destroy($kit);

        return $this->json(new \stdClass);
    }

    public function addItem(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $kit = $this->owned($id, $user);

        if (! $request->filled('account_id')) {
            return $this->error('`account_id` parameter is missing', 422);
        }

        $target = is_numeric($request->input('account_id'))
            ? Profile::query()->whereNull('status')->find((int) $request->input('account_id'))
            : null;

        if (! $target) {
            return $this->error('Record not found', 404);
        }

        $item = StarterKitService::addAccount($kit, $target);

        return $this->json(['collection_item' => StarterKitService::itemToMastodon($item)]);
    }

    public function removeItem(Request $request, $id, $itemId): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $kit = $this->owned($id, $user);

        $item = StarterKitItem::query()->with(['kit', 'profile'])->where('starter_kit_id', $kit->id)->find((int) $itemId);

        if (! $item) {
            return $this->error('Record not found', 404);
        }

        StarterKitService::removeItem($item);

        return $this->json(new \stdClass);
    }

    public function revokeItem(Request $request, $id, $itemId): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $kit = StarterKitService::find($id);
        $item = $kit ? StarterKitItem::query()->with(['kit', 'profile'])->where('starter_kit_id', $kit->id)->find((int) $itemId) : null;

        if (! $item) {
            return $this->error('Record not found', 404);
        }

        if ((int) $item->profile_id !== (int) $user->profile_id) {
            return $this->error('This action is not allowed', 403);
        }

        StarterKitService::revokeByMember($item);

        return $this->json(new \stdClass);
    }

    protected function owned($id, User $user): StarterKit
    {
        $kit = StarterKitService::find($id);

        abort_unless($kit && (int) $kit->profile_id === (int) $user->profile_id, 404, 'Record not found');

        return $kit;
    }

    protected function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user || ! $user->profile_id || $user->status, 403, 'This action is not allowed');

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'This action is outside the authorized scopes');
        }

        return $user;
    }

    protected function optionalViewer(Request $request): ?User
    {
        $user = $request->user() ?? Auth::guard('api')->user();

        if (! $user instanceof User || ! $user->profile_id || $user->status) {
            return null;
        }

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'This action is outside the authorized scopes');
        }

        return $user;
    }

    /**
     * @return array<string, string>
     */
    protected function links(string $path, int $offset, int $limit, int $total): array
    {
        $links = [];

        if ($offset + $limit < $total) {
            $links[] = '<'.url($path).'?'.http_build_query(['limit' => $limit, 'offset' => $offset + $limit]).'>; rel="next"';
        }

        if ($offset > 0) {
            $links[] = '<'.url($path).'?'.http_build_query(['limit' => $limit, 'offset' => max(0, $offset - $limit)]).'>; rel="prev"';
        }

        return $links ? ['Link' => implode(', ', $links)] : [];
    }

    protected function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function json(mixed $res, int $code = 200, array $headers = []): JsonResponse
    {
        return response()->json($res, $code, $headers, JSON_UNESCAPED_SLASHES);
    }
}
