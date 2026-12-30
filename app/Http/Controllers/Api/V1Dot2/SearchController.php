<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\ActorTypeService;
use App\Services\CollectionSearchService;
use App\Services\Federation\FederationPolicy;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupRemoteService;
use App\Services\Groups\GroupSearchService;
use App\Services\GroupService;
use App\Services\RemoteStarterKitService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\SearchApiV2Service;
use App\Services\StarterKitBrowseService;
use App\Services\StarterKitService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public const array TYPES = ['accounts', 'hashtags', 'statuses', 'collections', 'groups', 'starter_kits'];

    public const int GROUP_LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        return $this->respond($this->results($request, self::TYPES));
    }

    protected function results(Request $request, array $types): array
    {
        $user = $request->user();

        abort_if(! $user || ! $user->profile_id, 403);

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        $this->validate($request, [
            'q' => 'required|string|min:1|max:'.SearchApiV2Service::queryMax($request->input('q')),
            'type' => 'nullable|in:'.implode(',', $types),
            'resolve' => 'nullable',
            'limit' => 'nullable|integer|min:1|max:40',
            'offset' => 'nullable|integer|min:0|max:1000',
        ]);

        $res = array_fill_keys($types, []);
        $res['open'] = null;
        $res['not_allowed'] = null;

        if (UserRoleService::denies($user, 'can-view-discover')) {
            return $res;
        }

        $query = trim((string) $request->input('q'));
        $outside = FederationPolicy::island() ? FederationPolicy::lookupHost($query) : null;

        if ($outside !== null && ! FederationPolicy::allows($outside)) {
            $res['not_allowed'] = $outside;

            return $res;
        }
        $type = $request->input('type');
        $pid = (int) $user->profile_id;
        $withCollections = $type === null || $type === 'collections';
        $withGroups = ($type === null || $type === 'groups') && GroupService::enabled();
        $withKits = ($type === null || $type === 'starter_kits') && StarterKitService::enabled();
        $isLink = (bool) preg_match('#^https?://#i', $query);
        $isHandle = ! $isLink && (bool) preg_match(GroupRemoteService::HANDLE, $query);

        if ($isLink) {
            $linked = CollectionSearchService::resolveLink($query, $user);

            if ($linked) {
                $res['collections'] = $withCollections ? [$linked] : [];

                return $res;
            }

            $kit = $withKits ? RemoteStarterKitService::searchResult($query, $user, false) : null;

            if ($kit) {
                $res['starter_kits'] = [$kit];

                return $res;
            }
        }

        if ($withGroups && ($isLink || GroupSearchService::isGroupHandle($query))) {
            $found = GroupSearchService::open($query, $pid, $request->boolean('resolve'));

            if ($found) {
                return $this->opening($res, $found['group'], $found['post'], $pid);
            }

            if (GroupSearchService::isGroupHandle($query)) {
                return $res;
            }
        }

        if (in_array($type, [null, 'accounts', 'hashtags', 'statuses'], true)) {
            $base = SearchApiV2Service::query($request, false);

            foreach (['accounts', 'hashtags', 'statuses'] as $key) {
                $res[$key] = collect($base[$key] ?? [])->values()->all();
            }

            $res['statuses'] = array_map(
                fn ($status) => is_array($status) ? RemoteVideoService::decorate($status) : $status,
                $res['statuses']
            );
        }

        if ($withGroups && $request->boolean('resolve') && ($isHandle || $isLink)) {
            ActorTypeService::ensureMany(array_map(fn ($account) => $account['id'] ?? null, $res['accounts']));
        }

        if ($withGroups) {
            $actors = GroupSearchService::actorGroups(array_values(array_filter(array_map(fn ($account) => $account['id'] ?? null, $res['accounts']))));
            $res['accounts'] = array_values(array_filter($res['accounts'], fn ($account) => ! isset($actors[(int) ($account['id'] ?? 0)])));

            if ($isHandle && ! $this->namesPerson($res['accounts'], $query)) {
                $found = GroupSearchService::open($query, $pid, $request->boolean('resolve'));

                if ($found) {
                    return $this->opening($res, $found['group'], $found['post'], $pid);
                }
            }

            if (! $isLink) {
                $limit = min((int) $request->input('limit', self::GROUP_LIMIT), self::GROUP_LIMIT);
                $ids = array_values(array_unique([...GroupSearchService::named($query, $pid, $limit), ...array_filter(array_values($actors))]));
                $res['groups'] = GroupApiService::groups(array_slice($ids, 0, $limit), $pid);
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

        if ($withKits && $isLink && $res['collections'] === [] && $res['accounts'] === [] && $res['statuses'] === [] && $request->boolean('resolve')) {
            $kit = RemoteStarterKitService::searchResult($query, $user, true);
            $res['starter_kits'] = $kit ? [$kit] : [];
        } elseif ($withKits && ! $isLink) {
            $res['starter_kits'] = StarterKitBrowseService::search(
                $query,
                $pid,
                (int) $request->input('limit', 20),
                (int) $request->input('offset', 0)
            );
        }

        return $res;
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array<string, mixed>
     */
    protected function opening(array $res, Group $group, ?GroupPost $post, int $pid): array
    {
        $res['groups'] = GroupApiService::groups([$group->id], $pid);
        $res['open'] = [
            'type' => $post ? 'group_post' : 'group',
            'group_id' => (string) $group->id,
            'post_id' => $post ? (string) $post->id : null,
        ];

        return $res;
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     */
    protected function namesPerson(array $accounts, string $query): bool
    {
        $handle = strtolower(ltrim($query, '@'));

        foreach ($accounts as $account) {
            if (strtolower((string) ($account['acct'] ?? '')) !== $handle) {
                continue;
            }

            $type = Profile::query()->whereKey($account['id'] ?? 0)->value('actor_type');

            if ($type !== null && ($type !== 'Group' || RemoteVideoChannelService::isChannel($account['id'] ?? null))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $res
     */
    protected function respond(array $res): JsonResponse
    {
        return response()->json($res, 200, [], JSON_UNESCAPED_SLASHES);
    }
}
