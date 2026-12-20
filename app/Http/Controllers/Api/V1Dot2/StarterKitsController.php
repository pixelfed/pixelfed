<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\FollowerService;
use App\Services\MemberRoleService;
use App\Services\ProfileDisplayService;
use App\Services\RelationshipService;
use App\Services\RemoteActorRefresher;
use App\Services\RemoteStarterKitService;
use App\Services\SensitiveProfileService;
use App\Services\StarterKitBrowseService;
use App\Services\StarterKitConsentService;
use App\Services\StarterKitFollowService;
use App\Services\StarterKitPickService;
use App\Services\StarterKitReportService;
use App\Services\StarterKitService;
use App\Services\UserRoleService;
use App\Services\WebfingerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StarterKitsController extends Controller
{
    public const int PEOPLE_LIMIT = 10;

    public function show(Request $request, $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $kit = StarterKitService::findAny($id);

        abort_unless($kit && StarterKitService::canView($kit, $viewerId), 404, 'Record not found');

        $items = StarterKitService::visibleItems($kit, $viewerId);
        $members = $items->map(function (StarterKitItem $item) use ($viewerId) {
            $account = AccountService::get($item->profile_id, true);

            if (! $account) {
                return null;
            }

            $following = $viewerId ? (bool) FollowerService::follows((string) $viewerId, (string) $item->profile_id) : false;

            return [
                'item_id' => (string) $item->id,
                'state' => $item->stateName(),
                'account' => $account,
                'following' => $following,
                'requested' => $viewerId && ! $following ? StarterKitFollowService::requested($viewerId, (int) $item->profile_id) : false,
                'previews' => StarterKitService::previews((int) $item->profile_id),
            ];
        })->filter()->values();

        $followable = $viewerId
            ? $members->filter(fn (array $m) => $m['state'] === 'accepted' && ! $m['following'] && ! $m['requested'] && (int) $m['account']['id'] !== $viewerId)->count()
            : 0;

        if ($kit->isRemote() && $viewer) {
            RemoteStarterKitService::markOpened($kit, (int) $viewer->profile_id);
        }

        return response()->json([
            ...StarterKitService::toMastodon($kit, $viewerId, $items),
            ...StarterKitService::staffState($kit),
            ...StarterKitService::remoteState($kit),
            'sync' => $kit->isRemote() ? RemoteStarterKitService::refreshIfStale($kit, $viewer) : null,
            'feature_id' => $kit->isRemote() ? RemoteStarterKitService::featureId($kit, $viewerId) : null,
            'account' => AccountService::get($kit->profile_id, true),
            'is_owner' => $viewerId === (int) $kit->profile_id,
            'members' => $members->all(),
            'follow_all_count' => $followable,
            'max_items' => StarterKitService::maxItems(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $this->validate($request, [
            'scope' => ['nullable', Rule::in(StarterKitBrowseService::SCOPES)],
            'sort' => ['nullable', Rule::in(StarterKitBrowseService::SORTS)],
            'topic' => 'nullable|string|max:101',
            'q' => 'nullable|string|max:100',
            'languages' => 'nullable|string|max:200',
            'following' => 'nullable|boolean',
            'shelves' => 'nullable|boolean',
            'offset' => 'nullable|integer|min:0|max:1000',
            'limit' => 'nullable|integer|min:1|max:40',
        ]);

        if (! StarterKitService::enabled()) {
            return response()->json(['data' => [], 'meta' => ['next_offset' => null]]);
        }

        $result = StarterKitBrowseService::browse($viewer ? (int) $viewer->profile_id : null, [
            'scope' => $request->input('scope', 'local'),
            'sort' => $request->input('sort', 'popular'),
            'topic' => $request->input('topic'),
            'q' => $request->input('q'),
            'languages' => StarterKitBrowseService::languages($request->input('languages')),
            'following' => $request->boolean('following'),
            'shelves' => $request->boolean('shelves'),
            'offset' => (int) $request->input('offset', 0),
            'limit' => (int) $request->input('limit', StarterKitBrowseService::PAGE),
        ]);

        return response()->json(['data' => $result['data'], 'meta' => ['next_offset' => $result['next_offset']]]);
    }

    public function explore(Request $request): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $this->validate($request, [
            'scope' => ['nullable', Rule::in(StarterKitBrowseService::SCOPES)],
            'languages' => 'nullable|string|max:200',
        ]);

        $enabled = StarterKitService::enabled();
        $note = $viewer && $enabled ? StarterKitService::createBlock($viewer) : null;
        $owned = $viewer ? StarterKit::query()->where('profile_id', $viewer->profile_id)->count() : 0;
        $shelves = $enabled
            ? StarterKitBrowseService::explore(
                $viewer ? (int) $viewer->profile_id : null,
                (string) $request->input('scope', 'local'),
                StarterKitBrowseService::languages($request->input('languages'))
            )
            : ['picks' => [], 'following' => [], 'following_more' => false, 'topics' => []];

        return response()->json([
            ...$shelves,
            'enabled' => $enabled,
            'remote' => $enabled && StarterKitBrowseService::remoteEnabled(),
            'can_create' => $viewer !== null && $enabled && $note === null && $owned < StarterKitService::maxPerAccount(),
            'max_items' => StarterKitService::maxItems(),
        ]);
    }

    public function accountKits(Request $request, $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $owner = Profile::query()->whereNull('status')->find((int) $id);
        $empty = ['kit_style' => ProfileDisplayService::DEFAULTS['kit_style'], 'can_create' => false, 'create_note' => null, 'max_items' => StarterKitService::maxItems(), 'syncing' => false];

        if (! StarterKitService::enabled() || ! $owner || (! $viewerId && SensitiveProfileService::has($owner->id)) || ($viewerId && $viewerId !== (int) $owner->id && CollectionService::blocks((int) $owner->id, $viewerId))) {
            return response()->json(['data' => [], 'meta' => $empty]);
        }

        if ($owner->domain !== null) {
            $kits = RemoteStarterKitService::forProfile($owner, $viewerId);

            return response()->json([
                'data' => $kits->map(fn (StarterKit $kit) => StarterKitService::summary($kit, $viewerId))->values()->all(),
                'meta' => [...$empty, 'syncing' => RemoteStarterKitService::refreshActorIfStale($owner, $viewer)],
            ]);
        }

        $query = StarterKit::query()->with('profile')->where('profile_id', $owner->id);

        if ($viewerId !== (int) $owner->id) {
            $query->where('discoverable', true)->whereNull('hidden_at');
        }

        $kits = $query->orderByDesc('id')->limit(max(StarterKitService::maxPerAccount(), 40))->get();

        $data = $kits->map(fn (StarterKit $kit) => StarterKitService::summary($kit, $viewerId))->values()->all();

        $self = $viewerId === (int) $owner->id;
        $note = $self ? StarterKitService::createBlock($viewer) : null;

        return response()->json([
            'data' => $data,
            'meta' => [
                'kit_style' => ProfileDisplayService::get($owner->id, $owner->user_id)['kit_style'],
                'can_create' => $self && $note === null && count($data) < StarterKitService::maxPerAccount(),
                'create_note' => $note,
                'max_items' => StarterKitService::maxItems(),
                'syncing' => false,
            ],
        ]);
    }

    public function resolve(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $this->validate($request, [
            'url' => 'required|string|max:500',
        ]);

        $result = StarterKitService::enabled() ? RemoteStarterKitService::searchResult(trim((string) $request->input('url')), $user, true) : null;

        abort_unless($result !== null, 404, 'Record not found');

        return response()->json($result);
    }

    public function picker(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $this->validate($request, [
            'account_id' => 'required|numeric',
        ]);

        $curator = $user->profile;
        $target = Profile::query()->whereNull('status')->find((int) $request->input('account_id'));

        abort_unless($curator && $target, 404, 'Record not found');

        if (! StarterKitService::enabled()) {
            return response()->json(['available' => false]);
        }

        $target = app(RemoteActorRefresher::class)->withFeaturePolicy($target);
        $decision = StarterKitConsentService::decision($curator, $target);
        $consent = StarterKitConsentService::reason($curator, $target, $decision);

        if ($consent === StarterKitConsentService::REASON_HIDDEN) {
            return response()->json(['available' => false]);
        }

        $kits = StarterKit::query()
            ->where('profile_id', $curator->id)
            ->orderByDesc('id')
            ->limit(max(StarterKitService::maxPerAccount(), 40))
            ->get();
        $kitIds = $kits->pluck('id')->all();
        $active = [StarterKitItem::STATE_PENDING, StarterKitItem::STATE_ACCEPTED];

        $items = $kitIds
            ? StarterKitItem::query()->whereIn('starter_kit_id', $kitIds)->where('profile_id', $target->id)->get()->keyBy('starter_kit_id')
            : collect();
        $counts = $kitIds
            ? StarterKitItem::query()
                ->whereIn('starter_kit_id', $kitIds)
                ->whereIn('state', $active)
                ->groupBy('starter_kit_id')
                ->selectRaw('starter_kit_id, count(*) as total')
                ->pluck('total', 'starter_kit_id')
            : collect();
        $faces = $kitIds
            ? StarterKitItem::query()
                ->whereIn('starter_kit_id', $kitIds)
                ->where('state', StarterKitItem::STATE_ACCEPTED)
                ->orderBy('position')
                ->get(['starter_kit_id', 'profile_id'])
                ->groupBy('starter_kit_id')
            : collect();

        $max = StarterKitService::maxItems();
        $createNote = StarterKitService::createBlock($user);
        $canCreate = $createNote === null && $kits->count() < StarterKitService::maxPerAccount();

        $rows = $kits->map(function (StarterKit $kit) use ($items, $counts, $faces) {
            $item = $items->get($kit->id);

            return [
                'id' => (string) $kit->id,
                'name' => $kit->name,
                'url' => $kit->url(),
                'item_count' => (int) ($counts[$kit->id] ?? 0),
                'faces' => collect($faces->get($kit->id, []))
                    ->map(fn (StarterKitItem $face) => AccountService::get($face->profile_id, true))
                    ->filter()
                    ->take(4)
                    ->map(fn (array $a) => ['id' => (string) $a['id'], 'acct' => $a['acct'] ?? null, 'avatar' => $a['avatar'] ?? null])
                    ->values()
                    ->all(),
                'item' => $item ? ['id' => (string) $item->id, 'state' => $item->stateName()] : null,
            ];
        })->values()->all();

        $inAny = $items->contains(fn (StarterKitItem $item) => in_array($item->state, $active, true));
        $fresh = $kits->reject(fn (StarterKit $kit) => $items->has($kit->id));
        $open = $fresh->contains(fn (StarterKit $kit) => (int) ($counts[$kit->id] ?? 0) < $max);
        $reason = null;

        if (! $inAny) {
            if ($consent !== null) {
                $reason = $consent;
            } elseif ($kits->isEmpty() && $createNote !== null) {
                $reason = match (StarterKitService::createMode()) {
                    'established' => 'new_account',
                    'staff' => 'staff',
                    default => null,
                };

                if ($reason === null) {
                    return response()->json(['available' => false]);
                }
            } elseif ($fresh->isNotEmpty() && ! $open && ! $canCreate) {
                $reason = 'full';
            }
        }

        return response()->json([
            'available' => true,
            'decision' => $decision,
            'consent' => $consent,
            'reason' => $reason,
            'can_create' => $canCreate,
            'max_items' => $max,
            'kits' => $rows,
        ]);
    }

    public function people(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $this->validate($request, [
            'q' => 'required|string|min:1|max:100',
            'kit_id' => 'sometimes|nullable|numeric',
        ]);

        $curator = $user->profile;
        $query = trim((string) $request->input('q'));
        $ids = [];

        if (preg_match('/^@?[\w.\-]+@[\w\-]+(\.[\w\-]+)+$/u', $query)) {
            $resolved = WebfingerService::lookup('@'.ltrim($query, '@'));

            if (is_array($resolved) && isset($resolved['id'])) {
                $ids[] = (int) $resolved['id'];
            }
        }

        $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], ltrim($query, '@')).'%';

        $local = Profile::query()
            ->whereNull('status')
            ->where(fn ($w) => $w->whereRaw("username like ? escape '!'", [$like])->orWhereRaw("username like ? escape '!'", ['@'.$like]))
            ->where(fn ($w) => MemberRoleService::searchable($w, 'profiles.id', $query))
            ->orderByDesc('followers_count')
            ->limit(self::PEOPLE_LIMIT)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ids = array_values(array_unique([...$ids, ...$local]));

        return response()->json([
            'data' => $this->peopleRows($curator, $ids, $this->kitFor($request, $user)),
        ]);
    }

    public function suggested(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $this->validate($request, [
            'kit_id' => 'sometimes|nullable|numeric',
        ]);

        $kit = $this->kitFor($request, $user);
        $exclude = $kit ? StarterKitItem::query()->where('starter_kit_id', $kit->id)->pluck('profile_id')->map(fn ($id) => (int) $id)->all() : [];

        $ids = Follower::query()
            ->where('profile_id', $user->profile_id)
            ->orderByDesc('id')
            ->limit(60)
            ->pluck('following_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => in_array($id, $exclude, true))
            ->values()
            ->all();

        $rows = array_values(array_filter(
            $this->peopleRows($user->profile, $ids, $kit),
            fn (array $row) => StarterKitConsentService::addable($row['decision'])
        ));

        return response()->json(['data' => array_slice($rows, 0, self::PEOPLE_LIMIT)]);
    }

    public function followAll(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'follow');
        abort_if(UserRoleService::denies($user, 'can-follow'), 403, 'Invalid permissions for this action');

        $kit = StarterKitService::findAny($id);
        abort_unless($kit && StarterKitService::canView($kit, (int) $user->profile_id), 404, 'Record not found');

        $actor = $user->profile;
        $followed = [];
        $requested = [];
        $limitReached = false;

        foreach (StarterKitService::visibleItems($kit, (int) $user->profile_id) as $item) {
            if (! $item->isAccepted() || ! $item->profile) {
                continue;
            }

            if ($actor->following_count && $actor->following_count + count($followed) + count($requested) >= Follower::MAX_FOLLOWING) {
                $limitReached = true;
                break;
            }

            $result = StarterKitFollowService::follow($actor, $item->profile);

            if ($result === StarterKitFollowService::FOLLOWED) {
                $followed[] = (string) $item->profile_id;
            } elseif ($result === StarterKitFollowService::REQUESTED) {
                $requested[] = (string) $item->profile_id;
            }
        }

        StarterKitFollowService::record($kit, (int) $user->profile_id, [...$followed, ...$requested]);

        return response()->json([
            'followed' => $followed,
            'requested' => $requested,
            'limit_reached' => $limitReached,
            'relationships' => $this->relationships((int) $user->profile_id, [...$followed, ...$requested]),
        ]);
    }

    public function report(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $this->validate($request, [
            'type' => ['required', 'string', Rule::in(StarterKitReportService::TYPES)],
            'note' => 'sometimes|nullable|string|max:'.StarterKitReportService::NOTE_LIMIT,
        ]);

        $kit = StarterKitService::findAny($id);
        abort_unless($kit && StarterKitService::canView($kit, (int) $user->profile_id), 404, 'Record not found');

        StarterKitReportService::store($kit, $user->profile, (string) $request->input('type'), $request->input('note'));

        return response()->json(['reported' => true]);
    }

    public function welcome(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $viewerId = (int) $user->profile_id;

        $data = StarterKitPickService::kits()
            ->filter(fn (StarterKit $kit) => StarterKitService::canView($kit, $viewerId))
            ->map(function (StarterKit $kit) use ($viewerId) {
                $remaining = StarterKitItem::query()
                    ->where('starter_kit_id', $kit->id)
                    ->where('state', StarterKitItem::STATE_ACCEPTED)
                    ->pluck('profile_id')
                    ->map(fn ($id) => (int) $id)
                    ->reject(fn (int $id) => $id === $viewerId
                        || FollowerService::follows((string) $viewerId, (string) $id)
                        || StarterKitFollowService::requested($viewerId, $id))
                    ->count();

                return [
                    ...StarterKitService::summary($kit, $viewerId),
                    'account' => AccountService::get($kit->profile_id, true),
                    'follow_all_count' => $remaining,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'show' => StarterKitPickService::shouldWelcome($user),
        ]);
    }

    public function welcomeSeen(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        StarterKitPickService::markSeen((int) $user->id);

        return response()->json(['seen' => true]);
    }

    public function followed(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'follow');
        $this->validate($request, [
            'account_id' => 'required|numeric',
        ]);

        $kit = StarterKitService::findAny($id);
        abort_unless($kit && StarterKitService::canView($kit, (int) $user->profile_id), 404, 'Record not found');

        $targetId = (int) $request->input('account_id');
        $member = StarterKitItem::query()
            ->where('starter_kit_id', $kit->id)
            ->where('profile_id', $targetId)
            ->where('state', StarterKitItem::STATE_ACCEPTED)
            ->exists();

        $counted = $member
            && $targetId !== (int) $user->profile_id
            && StarterKitFollowService::followsFrom((int) $user->profile_id, $targetId)
            && StarterKitFollowService::record($kit, (int) $user->profile_id, [$targetId]) > 0;

        return response()->json(['counted' => $counted]);
    }

    public function unfollow(Request $request, $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'follow');
        $this->validate($request, [
            'account_ids' => 'required|array|min:1|max:'.StarterKitService::ITEMS_CEILING,
            'account_ids.*' => 'required|numeric',
        ]);

        $kit = StarterKitService::findAny($id);
        abort_unless($kit && StarterKitService::canView($kit, (int) $user->profile_id), 404, 'Record not found');

        $members = StarterKitItem::query()
            ->with('profile')
            ->where('starter_kit_id', $kit->id)
            ->whereIn('profile_id', array_map('intval', (array) $request->input('account_ids')))
            ->get();

        $done = [];

        foreach ($members as $item) {
            if ($item->profile && StarterKitFollowService::unfollow($user->profile, $item->profile)) {
                $done[] = (string) $item->profile_id;
            }
        }

        return response()->json([
            'unfollowed' => $done,
            'relationships' => $this->relationships((int) $user->profile_id, $done),
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    protected function peopleRows(Profile $curator, array $ids, ?StarterKit $kit): array
    {
        $states = $kit
            ? StarterKitItem::query()->where('starter_kit_id', $kit->id)->whereIn('profile_id', $ids)->get()->keyBy('profile_id')
            : collect();
        $profiles = Profile::query()->whereIn('id', $ids)->get()->keyBy('id');
        $refresher = app(RemoteActorRefresher::class);
        $rows = [];

        foreach ($ids as $id) {
            $profile = $profiles->get($id);

            if (! $profile || (int) $profile->id === (int) $curator->id) {
                continue;
            }

            $profile = $refresher->withFeaturePolicy($profile);

            $account = AccountService::get($profile->id, true);

            if (! $account) {
                continue;
            }

            $item = $states->get($profile->id);
            $decision = StarterKitConsentService::decision($curator, $profile);

            $rows[] = [
                'account' => $account,
                'decision' => $decision,
                'reason' => StarterKitConsentService::reason($curator, $profile, $decision),
                'item' => $item ? ['id' => (string) $item->id, 'state' => $item->stateName()] : null,
            ];
        }

        return $rows;
    }

    protected function kitFor(Request $request, User $user): ?StarterKit
    {
        if (! $request->filled('kit_id')) {
            return null;
        }

        $kit = StarterKitService::find($request->input('kit_id'));

        abort_unless($kit && (int) $kit->profile_id === (int) $user->profile_id, 404, 'Record not found');

        return $kit;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    protected function relationships(int $viewerId, array $ids): array
    {
        $out = [];

        foreach ($ids as $id) {
            $out[$id] = RelationshipService::get($viewerId, (int) $id);
        }

        return $out;
    }

    protected function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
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
            abort(403, 'Missing required scope: read');
        }

        return $user;
    }
}
