<?php

namespace App\Http\Controllers;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\ActivityPubSignedFetchService;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupDialectService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupModerationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\Groups\GroupRemoteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GroupFederationController extends Controller
{
    const OUTBOX_LIMIT = 20;

    const CONTENT_TYPE = 'application/activity+json';

    public function getGroupObject(Request $request, $id): JsonResponse
    {
        return $this->groupActorResponse($this->federatedGroup($id));
    }

    public function groupActorResponse(Group $group): JsonResponse
    {
        return $this->activityJson(GroupFederationService::actor($group));
    }

    public function outbox(Request $request, $id): JsonResponse|RedirectResponse
    {
        $group = $this->federatedGroup($id);

        if (! $this->wantsActivityPub($request)) {
            return redirect($group->url());
        }

        $url = GroupActivityBuilder::groupUrl($group, '/outbox');

        if (! $this->canReadContent($request, $group)) {
            return $this->activityJson([
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $url,
                'type' => 'OrderedCollection',
                'totalItems' => 0,
                'orderedItems' => [],
            ]);
        }

        $posts = GroupPost::query()->where('group_id', $group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->orderByDesc('id')
            ->limit(self::OUTBOX_LIMIT)
            ->get();

        $authors = Profile::query()->whereIn('id', $posts->pluck('profile_id')->unique()->all())
            ->whereNull('domain')
            ->whereNull('status')
            ->get()
            ->keyBy('id');

        $items = [];

        foreach ($posts as $post) {
            $author = $authors->get($post->profile_id);

            if (! $author instanceof Profile) {
                continue;
            }

            $items[] = GroupActivityBuilder::announce(
                $group,
                GroupActivityBuilder::create(GroupActivityBuilder::page($group, $post, $author)),
                GroupActivityBuilder::groupUrl($group, '/outbox/'.$post->id)
            );
        }

        foreach ($items as $index => $item) {
            unset($items[$index]['@context']);
        }

        return $this->activityJson([
            '@context' => GroupActivityBuilder::CONTEXT,
            'id' => $url,
            'type' => 'OrderedCollection',
            'totalItems' => GroupPost::query()->where('group_id', $group->id)->whereIn('type', GroupApiService::POST_TYPES)->count(),
            'orderedItems' => $items,
        ]);
    }

    public function wall(Request $request, $id): JsonResponse|RedirectResponse
    {
        $group = $this->federatedGroup($id);

        if (! $this->wantsActivityPub($request)) {
            return redirect($group->url());
        }

        $url = GroupActivityBuilder::wallUrl($group);
        $query = $this->canReadContent($request, $group) ? $this->wallPosts($group) : null;
        $total = $query ? (clone $query)->count() : 0;
        $last = max(1, (int) ceil($total / self::OUTBOX_LIMIT));

        if (! $request->has('page')) {
            return $this->activityJson([
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $url,
                'type' => 'OrderedCollection',
                'totalItems' => $total,
                'first' => $this->wallPage($group, $query, 1, $total, $last),
                ...($last > 1 ? ['last' => $url.'?page='.$last] : []),
            ]);
        }

        return $this->activityJson([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            ...$this->wallPage($group, $query, max(1, (int) $request->query('page')), $total, $last),
        ]);
    }

    /**
     * @return Builder<GroupPost>
     */
    protected function wallPosts(Group $group): Builder
    {
        $domains = Profile::query()
            ->whereIn('id', GroupPost::query()->where('group_id', $group->id)->whereNotNull('remote_url')->select('profile_id'))
            ->whereNotNull('domain')
            ->distinct()
            ->pluck('domain')
            ->filter(fn ($domain) => is_string($domain) && GroupDialectService::ofDomain($domain) === GroupDialectService::WALL)
            ->values()
            ->all();

        return GroupPost::query()
            ->where('group_id', $group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->where(function (Builder $query) use ($domains) {
                $query->whereNull('remote_url');

                if ($domains !== []) {
                    $query->orWhereIn('profile_id', Profile::query()->whereIn('domain', $domains)->select('id'));
                }
            });
    }

    /**
     * @param  Builder<GroupPost>|null  $query
     * @return array<string, mixed>
     */
    protected function wallPage(Group $group, ?Builder $query, int $page, int $total, int $last): array
    {
        $url = GroupActivityBuilder::wallUrl($group);
        $items = $query !== null && $page <= $last
            ? (clone $query)->orderByDesc('id')
                ->offset(($page - 1) * self::OUTBOX_LIMIT)
                ->limit(self::OUTBOX_LIMIT)
                ->get()
                ->map(fn (GroupPost $post) => GroupActivityBuilder::postObjectId($group, $post))
                ->values()
                ->all()
            : [];

        return [
            'id' => $url.'?page='.$page,
            'type' => 'OrderedCollectionPage',
            'partOf' => $url,
            'totalItems' => $total,
            'orderedItems' => $items,
            ...($page > 1 ? ['prev' => $url.'?page='.min($page - 1, $last)] : []),
            ...($page < $last ? ['next' => $url.'?page='.($page + 1)] : []),
        ];
    }

    public function followers(Request $request, $id): JsonResponse|RedirectResponse
    {
        $group = $this->federatedGroup($id);

        if ($request->has('is_follower')) {
            return $this->isFollower($request, $group);
        }

        if (! $this->wantsActivityPub($request)) {
            return redirect($group->url());
        }

        return $this->activityJson([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => GroupActivityBuilder::groupUrl($group, '/followers'),
            'type' => 'Collection',
            'totalItems' => $group->members()->whereJoinRequest(false)->count(),
        ]);
    }

    public function moderators(Request $request, $id): JsonResponse|RedirectResponse
    {
        $group = $this->federatedGroup($id);

        if (! $this->wantsActivityPub($request)) {
            return redirect($group->url());
        }

        $items = GroupFederationService::moderatorUrls($group);

        return $this->activityJson([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => GroupActivityBuilder::groupUrl($group, '/moderators'),
            'type' => 'OrderedCollection',
            'totalItems' => count($items),
            'orderedItems' => $items,
        ]);
    }

    public function featured(Request $request, $id): JsonResponse|RedirectResponse
    {
        $group = $this->federatedGroup($id);

        if (! $this->wantsActivityPub($request)) {
            return redirect($group->url());
        }

        $items = [];

        if ($this->canReadContent($request, $group)) {
            $posts = GroupModerationService::pinned($group);
            $authors = Profile::query()->whereIn('id', $posts->pluck('profile_id')->unique()->all())
                ->whereNull('status')
                ->get()
                ->keyBy('id');

            foreach ($posts as $post) {
                $author = $authors->get($post->profile_id);

                if ($author instanceof Profile) {
                    $items[] = GroupActivityBuilder::page($group, $post, $author);
                }
            }
        }

        return $this->activityJson([
            '@context' => GroupActivityBuilder::CONTEXT,
            'id' => GroupActivityBuilder::featuredUrl($group),
            'type' => 'OrderedCollection',
            'totalItems' => count($items),
            'orderedItems' => $items,
        ]);
    }

    public function getStatusObject(Request $request, $gid, $sid): JsonResponse|RedirectResponse
    {
        return $this->postObjectResponse($request, $this->federatedGroup($gid), $sid);
    }

    public function postObjectResponse(Request $request, Group $group, $sid): JsonResponse|RedirectResponse
    {
        abort_unless($this->canServe($request, $group), 404);

        $post = GroupPost::query()->where('group_id', $group->id)->whereIn('type', GroupApiService::POST_TYPES)->findOrFail($sid);

        if ($post->remote_url) {
            return redirect()->away($post->remote_url);
        }

        $author = $this->localAuthor($post->profile_id);

        $page = GroupActivityBuilder::page($group, $post, $author);

        return $this->activityJson(['@context' => GroupActivityBuilder::CONTEXT, ...$page]);
    }

    public function comment(Request $request, $gid, $cid): JsonResponse|RedirectResponse
    {
        $group = Group::query()->whereNull('status')->findOrFail($gid);
        $comment = GroupComment::query()->where('group_id', $group->id)->findOrFail($cid);

        if (! $this->wantsActivityPub($request)) {
            return redirect(url('/groups/'.$group->id.'/p/'.$comment->status_id).'?'.http_build_query([
                'thread' => (string) ($comment->in_reply_to_id ?: $comment->id),
                'comment' => (string) $comment->id,
            ]));
        }

        abort_unless((GroupFederationService::federates($group) || GroupRemoteService::isRemote($group)) && $this->canServe($request, $group), 404);

        if ($comment->remote_url) {
            return redirect()->away($comment->remote_url);
        }

        $author = $this->localAuthor($comment->profile_id);
        $note = GroupActivityBuilder::note($group, $comment, $author);

        return $this->activityJson(['@context' => GroupActivityBuilder::CONTEXT, ...$note]);
    }

    protected function federatedGroup($id): Group
    {
        $group = Group::query()->where('local', true)->whereNull('status')->findOrFail($id);

        abort_unless(GroupFederationService::federates($group), 404);

        return $group;
    }

    protected function isFollower(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->is_private, 400, 'Only private groups answer membership checks.');

        $actor = $request->query('is_follower');
        $host = is_string($actor) && str_starts_with(strtolower($actor), 'https://') ? parse_url($actor, PHP_URL_HOST) : null;
        $signer = ActivityPubSignedFetchService::verify($request);

        abort_unless(
            is_string($host)
                && $signer
                && GroupFederationService::sharesContent($group)
                && GroupPrivacyService::memberServer($group, $signer->domain)
                && GroupPrivacyService::memberServer($group, $host),
            404
        );

        return $this->activityJson([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => GroupActivityBuilder::followersUrl($group),
            'type' => 'Collection',
            'totalItems' => $group->members()->whereJoinRequest(false)->count(),
        ]);
    }

    protected function canServe(Request $request, Group $group): bool
    {
        if (GroupRemoteService::isRemote($group)) {
            if (! $group->is_private) {
                return true;
            }

            $signer = ActivityPubSignedFetchService::verify($request);

            return $signer !== null && GroupPrivacyService::follows($group, $signer);
        }

        return $this->canReadContent($request, $group);
    }

    protected function canReadContent(Request $request, Group $group): bool
    {
        if (! GroupFederationService::sharesContent($group)) {
            return false;
        }

        if ($group->is_private) {
            $signer = ActivityPubSignedFetchService::verify($request);

            return $signer !== null && GroupPrivacyService::memberServer($group, $signer->domain);
        }

        if (GroupApiService::signedInOnly($group)) {
            return ActivityPubSignedFetchService::verify($request) !== null;
        }

        return true;
    }

    protected function localAuthor(?int $profileId): Profile
    {
        $author = $profileId ? Profile::query()->whereNull('domain')->whereNull('status')->find($profileId) : null;

        abort_unless($author, 404);

        return $author;
    }

    protected function wantsActivityPub(Request $request): bool
    {
        $accept = strtolower((string) $request->header('Accept'));

        return str_contains($accept, 'application/activity+json') || str_contains($accept, 'application/ld+json');
    }

    protected function activityJson(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Content-Type' => self::CONTENT_TYPE], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
