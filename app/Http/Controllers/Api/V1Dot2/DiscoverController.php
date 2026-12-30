<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Http\Controllers\Controller;
use App\Models\DiscoverFeedback;
use App\Models\Status;
use App\Models\User;
use App\Services\DiscoverFeedService;
use App\Services\DiscoverRankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscoverController extends Controller
{
    use ViewsStatuses;

    public const int MAX_LIMIT = 40;

    public function index(Request $request): JsonResponse
    {
        $viewer = $this->viewerOrGuest($request);
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $setting = $viewerId ? DiscoverFeedService::settings($viewerId) : null;

        if ($viewerId) {
            DiscoverFeedService::warm($viewerId, $setting);
        }

        return response()->json([
            'feeds' => [DiscoverFeedService::FEED_FOR_YOU, DiscoverFeedService::FEED_TRENDING],
            'categories' => DiscoverRankingService::activeCategories(),
            'state' => DiscoverFeedService::state($viewerId, $setting),
            'settings' => $setting ? DiscoverFeedService::present($setting) : null,
        ]);
    }

    public function posts(Request $request): JsonResponse
    {
        $viewer = $this->viewerOrGuest($request);
        $viewerId = $viewer ? (int) $viewer->profile_id : null;

        $this->validate($request, [
            'feed' => 'sometimes|string|max:100',
            'cursor' => 'sometimes|nullable|string|max:20',
            'limit' => 'sometimes|integer|min:1|max:'.self::MAX_LIMIT,
        ]);

        $feed = (string) $request->input('feed', DiscoverFeedService::FEED_FOR_YOU);
        $page = DiscoverFeedService::page($viewerId, $feed, $request->input('cursor'), (int) $request->input('limit', DiscoverFeedService::PAGE_SIZE));

        abort_if($page === null, 404, 'Record not found');

        $statuses = array_values(array_filter(
            $this->statuses($page['ids'], $viewerId),
            fn (array $status) => empty($status['sensitive']) && ($status['visibility'] ?? null) === 'public'
        ));

        return response()->json([
            'data' => $statuses,
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'feed' => $feed,
                'state' => $feed === DiscoverFeedService::FEED_FOR_YOU ? DiscoverFeedService::state($viewerId) : DiscoverFeedService::STATE_POPULAR,
            ],
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return response()->json(DiscoverFeedService::present(DiscoverFeedService::settings((int) $user->profile_id)));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'personalized' => 'sometimes|boolean',
            'show_own_posts' => 'sometimes|boolean',
            'in_navigation' => 'sometimes|boolean',
            'intro_seen' => 'sometimes|accepted',
        ]);

        $setting = DiscoverFeedService::update((int) $user->profile_id, [
            ...($request->has('personalized') ? ['personalized' => $request->boolean('personalized')] : []),
            ...($request->has('show_own_posts') ? ['show_own_posts' => $request->boolean('show_own_posts')] : []),
            ...($request->has('in_navigation') ? ['in_navigation' => $request->boolean('in_navigation')] : []),
            ...($request->boolean('intro_seen') ? ['intro_seen' => true] : []),
        ]);

        return response()->json(DiscoverFeedService::present($setting));
    }

    public function reset(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        return response()->json(DiscoverFeedService::present(DiscoverFeedService::reset((int) $user->profile_id)));
    }

    public function hide(Request $request): JsonResponse
    {
        return $this->feedback($request, true);
    }

    public function unhide(Request $request): JsonResponse
    {
        return $this->feedback($request, false);
    }

    private function feedback(Request $request, bool $hide): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'status_id' => 'required|numeric',
            'kind' => ['sometimes', 'string', Rule::in(DiscoverFeedback::KINDS)],
        ]);

        $status = Status::query()->whereNull('deleted_at')->find((int) $request->input('status_id'));

        abort_unless($status && $status->profile_id, 404, 'Record not found');

        $kind = (string) $request->input('kind', DiscoverFeedback::KIND_POST);

        if ($hide) {
            DiscoverFeedService::hide((int) $user->profile_id, (int) $status->id, (int) $status->profile_id, $kind);
        } else {
            DiscoverFeedService::unhide((int) $user->profile_id, (int) $status->id, (int) $status->profile_id, $kind);
        }

        return response()->json([
            'status_id' => (string) $status->id,
            'kind' => $kind,
            'hidden' => $hide,
        ]);
    }

    private function viewerOrGuest(Request $request): ?User
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && ! config_cache('instance.discover.public'), 403, 'Log in to see Discover');

        return $viewer;
    }

    private function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }
}
