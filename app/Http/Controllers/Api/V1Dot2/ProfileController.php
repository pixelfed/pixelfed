<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\ProfileAlias;
use App\Models\RemoteVideo;
use App\Models\StarterKit;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\Federation\ProfileBackfillService;
use App\Services\FollowerService;
use App\Services\Groups\GroupSearchService;
use App\Services\InstanceService;
use App\Services\Media\FocalPoint;
use App\Services\PortfolioService;
use App\Services\ProfileDisplayService;
use App\Services\ProfileFieldService;
use App\Services\PublicContentService;
use App\Services\RelationshipService;
use App\Services\RemoteCollectionService;
use App\Services\RemoteStarterKitService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\SensitiveProfileService;
use App\Services\StarterKitService;
use App\Services\StatusService;
use App\Services\StoryIndexService;
use App\Services\UserFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    use ViewsStatuses;

    public const POSTS_LIMIT = 21;

    public const BANNER_LIMIT = 5;

    public const MUTUALS_PREVIEW = 3;

    public const MEDIA_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album', 'loop', RemoteVideo::STATUS_TYPE];

    public function show(Request $request, string $acct): JsonResponse
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $profile = $this->resolve($acct);

        if ($profile === null) {
            abort(404, 'Record not found');
        }

        SensitiveProfileService::abortForGuest($viewer, $profile->id, ltrim((string) $profile->username, '@'));

        $local = $profile->domain === null && $profile->user_id !== null;
        $actor = $profile->domain !== null ? Profile::query()->find($profile->id) : null;
        $group = $actor ? GroupSearchService::ofActor($actor, $viewer !== null) : null;
        $account = $viewer ? AccountService::get($profile->id, true) : PublicContentService::account($profile->id);

        if (! is_array($account) || ! isset($account['id']) || PublicContentService::bannedUrl($account['url'] ?? null)) {
            abort(404, 'Record not found');
        }

        $pid = (int) $account['id'];
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $isOwner = $viewerId === $pid;
        $other = $viewerId !== null && ! $isOwner;
        $relationship = $other ? RelationshipService::get($viewerId, $pid) : null;
        $following = $other && (bool) ($relationship['following'] ?? false);
        $moved = data_get($account, 'moved.id') !== null;
        $blocked = $other && UserFilterService::isBlockedBy($viewerId, $pid);
        $canView = ! $moved && ! $blocked && ($isOwner || ! ($account['locked'] ?? false) || $following);

        $pinned = $canView ? $this->pinned($pid, $viewerId) : [];
        $posts = $canView ? $this->posts($pid, $viewerId, $isOwner || $following) : [];
        $layout = Profile::headerLayout($profile->profile_layout, $local);
        $display = $local ? ProfileDisplayService::get($pid, (int) $profile->user_id) : ProfileDisplayService::DEFAULTS;

        $videoChannel = $local ? null : RemoteVideoChannelService::profile($pid);

        if (($videoChannel['kind'] ?? null) === 'channel') {
            $account['statuses_count'] = RemoteVideoChannelService::videoCount($pid);
        }

        $remote = ! $local && $canView ? Profile::query()->find($pid) : null;
        $pinnedCollections = $local && $canView
            ? CollectionService::pinnedFor($pid, $display['pinned_collections'], $viewerId)
            : ($remote ? RemoteCollectionService::pinnedFor($remote, $viewerId) : []);

        return $this->json([
            'account' => $account,
            'layout' => $layout,
            'display' => $display,
            'can_view_posts' => $canView,
            'pinned' => $pinned,
            'pinned_collections' => $pinnedCollections,
            'pinned_collections_syncing' => $remote && $viewer ? RemoteCollectionService::refreshActorIfStale($remote, 'pinned', $viewer) : false,
            'starter_kits_count' => $local ? $this->starterKitsCount($pid, $viewerId, $isOwner) : ($remote ? RemoteStarterKitService::forProfile($remote, $viewerId)->count() : 0),
            'starter_kits_syncing' => $remote && $viewer ? RemoteStarterKitService::refreshActorIfStale($remote, $viewer) : false,
            'posts' => $posts,
            'banner' => $layout === 'banner' ? $this->banner(array_merge($pinned, $posts)) : [],
            'relationship' => $relationship,
            'mutuals' => $other && $canView && ! ($local && $this->hidesFollowers($pid, (int) $profile->user_id)) ? $this->mutuals($viewerId, $pid) : null,
            'stats' => $local ? $this->stats($pid, (int) $profile->user_id, $isOwner) : null,
            'group' => $group ? ['id' => (string) $group->id] : null,
            'story' => $viewerId !== null && ($isOwner || $following) ? $this->story($pid, $viewerId, $isOwner) : null,
            'portfolio_url' => $local ? PortfolioService::link($pid) : null,
            'links' => ProfileFieldService::links($pid),
            'video_channel' => $videoChannel,
            'posts_backfill' => $remote && ! $group ? $this->backfill($remote, $viewerId) : null,
        ]);
    }

    public function card(Request $request, string $acct): JsonResponse
    {
        $view = $this->view($request, $acct, false);
        $account = $view['account'];
        $pid = (int) $account['id'];
        $userId = (int) $view['profile']->user_id;
        $open = ! ($account['locked'] ?? false) && data_get($account, 'moved.id') === null;

        return $this->json([
            'account' => $account,
            'mutuals' => $view['other'] && $open && ! ($view['local'] && $this->hidesFollowers($pid, $userId))
                ? $this->mutuals((int) $view['viewer_id'], $pid)
                : null,
            'stats' => $view['local'] ? $this->stats($pid, $userId, $view['is_owner']) : null,
        ]);
    }

    public function details(Request $request, string $acct): JsonResponse
    {
        $view = $this->view($request, $acct);
        $account = $view['account'];
        $pid = (int) $account['id'];
        $local = $view['local'];
        $host = (string) (config('pixelfed.domain.app') ?: parse_url((string) config('app.url'), PHP_URL_HOST));
        $seen = $account['created_at'] ?? null;

        return $this->json([
            'local' => $local,
            'admin' => $local && (bool) ($account['is_admin'] ?? false),
            'joined_at' => $local ? $seen : null,
            'first_seen_at' => $local ? null : $seen,
            'server' => [
                'domain' => $local ? $host : $view['profile']->domain,
                'software' => $local ? 'pixelfed' : InstanceService::software($view['profile']->domain),
            ],
            'verified_links' => array_values(array_map(
                fn (array $link) => ['name' => $link['name'], 'value' => $link['value'], 'url' => $link['url']],
                array_filter(ProfileFieldService::links($pid), fn (array $link) => $link['verified_at'] !== null && $link['url'] !== null)
            )),
            'last_post_at' => $view['can_view'] ? $this->lastPostAt($pid, $view['is_owner'] || $view['following']) : null,
            'moved_from' => $local ? $this->movedFrom($pid, $host) : [],
            'handle' => $local ? $account['username'].'@'.$host : $account['acct'],
        ]);
    }

    private function view(Request $request, string $acct, bool $withRelationship = true): array
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $profile = $this->resolve($acct);

        abort_if($profile === null, 404, 'Record not found');

        SensitiveProfileService::abortForGuest($viewer, $profile->id, ltrim((string) $profile->username, '@'));

        $account = $viewer ? AccountService::get($profile->id, true) : PublicContentService::account($profile->id);

        if (! is_array($account) || ! isset($account['id']) || PublicContentService::bannedUrl($account['url'] ?? null)) {
            abort(404, 'Record not found');
        }

        $pid = (int) $account['id'];
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $isOwner = $viewerId === $pid;
        $other = $viewerId !== null && ! $isOwner;
        $relationship = $other && $withRelationship ? RelationshipService::get($viewerId, $pid) : null;
        $following = $other && (bool) ($relationship['following'] ?? false);
        $moved = data_get($account, 'moved.id') !== null;
        $blocked = $other && UserFilterService::isBlockedBy($viewerId, $pid);

        return [
            'profile' => $profile,
            'account' => $account,
            'local' => $profile->domain === null && $profile->user_id !== null,
            'viewer_id' => $viewerId,
            'is_owner' => $isOwner,
            'other' => $other,
            'relationship' => $relationship,
            'following' => $following,
            'can_view' => ! $moved && ! $blocked && ($isOwner || ! ($account['locked'] ?? false) || $following),
        ];
    }

    private function lastPostAt(int $pid, bool $includePrivate): ?string
    {
        $at = DB::table('statuses')
            ->where('profile_id', $pid)
            ->whereNull('deleted_at')
            ->whereIn('scope', $includePrivate ? ['public', 'unlisted', 'private'] : ['public', 'unlisted'])
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->orderByDesc('id')
            ->value('created_at');

        return $at ? Carbon::parse($at)->toJSON() : null;
    }

    private function movedFrom(int $pid, string $host): array
    {
        $out = [];

        foreach (ProfileAlias::query()->where('profile_id', $pid)->orderBy('id')->pluck('acct') as $acct) {
            $acct = ltrim((string) $acct, '@');
            [$name, $domain] = array_pad(explode('@', $acct, 2), 2, null);

            if (! $name) {
                continue;
            }

            $username = $domain === null || strtolower($domain) === strtolower($host) ? $name : '@'.$acct;
            $target = DB::table('profiles')->where('username', $username)->whereNull('deleted_at')->value('moved_to_profile_id');

            if ((int) $target === $pid) {
                $out[] = $acct;
            }
        }

        return $out;
    }

    public function backfillState(Request $request, string $acct): JsonResponse
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $found = $this->resolve($acct);
        $profile = $found !== null && $found->domain !== null ? Profile::query()->find($found->id) : null;

        abort_if(! $profile || PublicContentService::bannedUrl($profile->remote_url), 404, 'Record not found');

        SensitiveProfileService::abortForGuest($viewer, $profile->id, ltrim((string) $profile->username, '@'));

        return $this->json(['backfill' => $this->backfill($profile, null)]);
    }

    private function backfill(Profile $profile, ?int $viewerId): ?array
    {
        return $viewerId !== null ? ProfileBackfillService::queue($profile, $viewerId) : ProfileBackfillService::meta($profile);
    }

    /**
     * @return array{count: int, seen: bool}|null
     */
    private function story(int $pid, int $viewerId, bool $isOwner): ?array
    {
        if (! (bool) config_cache('instance.stories.enabled')) {
            return null;
        }

        $index = app(StoryIndexService::class);
        $ids = $index->activeStoryIds($pid);

        if ($ids === []) {
            return null;
        }

        $seen = $isOwner || array_diff($ids, array_map('strval', $index->seenStoryIds($viewerId, $pid))) === [];

        return ['count' => count($ids), 'seen' => $seen];
    }

    /**
     * @return array{followers: array{hidden: bool, count: int|null}, following: array{hidden: bool, count: int|null}}
     */
    private function stats(int $pid, int $userId, bool $isOwner): array
    {
        $followers = $this->hidesFollowers($pid, $userId);
        $following = $this->hidesFollowing($pid, $userId);
        $counts = null;

        if ($isOwner && ($followers || $following) && $this->showsCountsToSelf($userId)) {
            $counts = DB::table('profiles')->where('id', $pid)->first(['followers_count', 'following_count']);
        }

        return [
            'followers' => ['hidden' => $followers, 'count' => $followers && $counts ? (int) $counts->followers_count : null],
            'following' => ['hidden' => $following, 'count' => $following && $counts ? (int) $counts->following_count : null],
        ];
    }

    private function showsCountsToSelf(int $userId): bool
    {
        $other = DB::table('user_settings')->where('user_id', $userId)->value('other');
        $other = is_string($other) ? json_decode($other, true) : null;

        return ! is_array($other) || ($other['show_counts_to_self'] ?? true) !== false;
    }

    private function starterKitsCount(int $pid, ?int $viewerId, bool $isOwner): int
    {
        if (! StarterKitService::enabled() || ($viewerId !== null && ! $isOwner && CollectionService::blocks($pid, $viewerId))) {
            return 0;
        }

        return StarterKit::query()
            ->where('profile_id', $pid)
            ->when(! $isOwner, fn ($query) => $query->where('discoverable', true)->whereNull('hidden_at'))
            ->count();
    }

    private function resolve(string $acct): ?\stdClass
    {
        $acct = ltrim(trim($acct), '@');
        $parts = explode('@', $acct);

        if ($acct === '' || strlen($acct) > 200 || count($parts) > 2 || $parts[0] === '') {
            return null;
        }

        $domain = isset($parts[1]) ? strtolower($parts[1]) : null;

        if ($domain === '') {
            return null;
        }

        $local = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $lookup = ($domain === null || $domain === $local) ? $parts[0] : '@'.$parts[0].'@'.$domain;

        $profile = DB::table('profiles')
            ->select(['id', 'username', 'domain', 'user_id', 'status', 'profile_layout'])
            ->where('username', $lookup)
            ->whereNull('deleted_at')
            ->first();

        return $profile !== null && $profile->status === null ? $profile : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pinned(int $pid, ?int $viewerId): array
    {
        $ids = DB::table('statuses')
            ->where('profile_id', $pid)
            ->whereNull('deleted_at')
            ->whereNotNull('pinned_order')
            ->where('scope', 'public')
            ->whereNull('reblog_of_id')
            ->orderBy('pinned_order')
            ->limit(StatusService::MAX_PINNED)
            ->pluck('id')
            ->all();

        return $this->statuses($ids, $viewerId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function posts(int $pid, ?int $viewerId, bool $includePrivate): array
    {
        $scopes = $includePrivate ? ['public', 'unlisted', 'private'] : ['public', 'unlisted'];

        $ids = DB::table('statuses')
            ->when(
                RemoteVideoChannelService::isChannel($pid),
                fn ($query) => $query->whereIn('id', RemoteVideoChannelService::statusIds($pid)->toBase()),
                fn ($query) => $query->where('profile_id', $pid)
            )
            ->whereNull('deleted_at')
            ->whereIn('scope', $scopes)
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->whereIn('type', $viewerId === null ? PublicContentService::MEDIA_TYPES : self::MEDIA_TYPES)
            ->orderByDesc('id')
            ->limit(self::POSTS_LIMIT)
            ->pluck('id')
            ->all();

        return $this->statuses($ids, $viewerId);
    }

    /**
     * @param  list<array<string, mixed>>  $statuses
     * @return list<array<string, mixed>>
     */
    private function banner(array $statuses): array
    {
        $out = [];
        $seen = [];

        foreach ($statuses as $status) {
            $id = (string) $status['id'];

            if (isset($seen[$id]) || ($status['visibility'] ?? null) !== 'public' || ! empty($status['sensitive']) || trim((string) ($status['spoiler_text'] ?? '')) !== '') {
                continue;
            }

            $seen[$id] = true;
            $media = $status['media_attachments'][0] ?? null;

            if (! is_array($media)) {
                continue;
            }

            $video = in_array($media['type'] ?? null, ['video', 'gifv'], true);
            $preview = $media['preview_url'] ?? null;
            $full = $video ? $preview : ($media['url'] ?? $preview);

            if (! is_string($preview) || $preview === '' || ! is_string($full) || $full === '' || Str::endsWith($preview, ['no-preview.png', 'no-preview.jpg'])) {
                continue;
            }

            $out[] = [
                'status_id' => $id,
                'url' => $full,
                'preview_url' => $preview,
                'blurhash' => $media['blurhash'] ?? null,
                'focus' => $video ? null : FocalPoint::fromPayload($media),
                'width' => data_get($media, 'meta.original.width'),
                'height' => data_get($media, 'meta.original.height'),
            ];

            if (count($out) >= self::BANNER_LIMIT) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array{count: int, accounts: list<array<string, mixed>>}
     */
    private function mutuals(int $viewerId, int $pid): array
    {
        $ids = array_values((array) FollowerService::mutualAccounts($viewerId, $pid));
        $accounts = [];

        foreach ($ids as $id) {
            $account = AccountService::get($id, true);

            if (! is_array($account) || ! isset($account['id'])) {
                continue;
            }

            $accounts[] = [
                'id' => (string) $account['id'],
                'username' => $account['username'] ?? null,
                'acct' => $account['acct'] ?? null,
                'avatar' => $account['avatar'] ?? null,
            ];

            if (count($accounts) >= self::MUTUALS_PREVIEW) {
                break;
            }
        }

        return ['count' => count($ids), 'accounts' => $accounts];
    }

    private function hidesFollowers(int $pid, int $userId): bool
    {
        return (bool) Cache::remember('pf:acct-trans:hideFollowers:'.$pid, 2592000, function () use ($userId) {
            $shown = DB::table('user_settings')->where('user_id', $userId)->value('show_profile_follower_count');

            return $shown !== null && ! $shown;
        });
    }

    private function hidesFollowing(int $pid, int $userId): bool
    {
        return (bool) Cache::remember('pf:acct-trans:hideFollowing:'.$pid, 2592000, function () use ($userId) {
            $shown = DB::table('user_settings')->where('user_id', $userId)->value('show_profile_following_count');

            return $shown !== null && ! $shown;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
