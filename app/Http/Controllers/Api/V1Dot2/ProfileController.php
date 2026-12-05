<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\FollowerService;
use App\Services\ProfileDisplayService;
use App\Services\PublicContentService;
use App\Services\RelationshipService;
use App\Services\RemoteCollectionService;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    use ViewsStatuses;

    public const POSTS_LIMIT = 21;

    public const BANNER_LIMIT = 5;

    public const MUTUALS_PREVIEW = 3;

    public const MEDIA_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album', 'loop'];

    public function show(Request $request, string $acct): JsonResponse
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $profile = $this->resolve($acct);

        if ($profile === null) {
            abort(404, 'Record not found');
        }

        $local = $profile->domain === null && $profile->user_id !== null;
        $account = $viewer ? AccountService::get($profile->id, true) : PublicContentService::account($profile->id);

        if (! is_array($account) || ! isset($account['id']) || PublicContentService::bannedUrl($account['url'] ?? null)) {
            abort(404, 'Record not found');
        }

        $pid = (int) $account['id'];
        $viewerId = $viewer ? (int) $viewer->profile_id : null;
        $isOwner = $viewerId === $pid;
        $following = $viewerId !== null && ! $isOwner && FollowerService::follows((string) $viewerId, (string) $pid);
        $moved = data_get($account, 'moved.id') !== null;
        $canView = ! $moved && ($isOwner || ! ($account['locked'] ?? false) || $following);

        $pinned = $canView ? $this->pinned($pid, $viewerId) : [];
        $posts = $canView ? $this->posts($pid, $viewerId, $isOwner || $following) : [];
        $layout = Profile::headerLayout($profile->profile_layout, $local);
        $other = $viewerId !== null && ! $isOwner;
        $display = $local ? ProfileDisplayService::get($pid, (int) $profile->user_id) : ProfileDisplayService::DEFAULTS;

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
            'starter_kits_count' => $local ? $this->starterKitsCount($pid, $viewerId, $isOwner) : 0,
            'posts' => $posts,
            'banner' => $layout === 'banner' ? $this->banner(array_merge($pinned, $posts)) : [],
            'relationship' => $other ? RelationshipService::get($viewerId, $pid) : null,
            'mutuals' => $other && $canView && ! ($local && $this->hidesFollowers($pid, (int) $profile->user_id)) ? $this->mutuals($viewerId, $pid) : null,
        ]);
    }

    private function starterKitsCount(int $pid, ?int $viewerId, bool $isOwner): int
    {
        if ($viewerId !== null && ! $isOwner && CollectionService::blocks($pid, $viewerId)) {
            return 0;
        }

        return StarterKit::query()
            ->where('profile_id', $pid)
            ->when(! $isOwner, fn ($query) => $query->where('discoverable', true))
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
            ->select(['id', 'domain', 'user_id', 'status', 'profile_layout'])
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
            ->where('profile_id', $pid)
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
     * @param  array<int, mixed>  $ids
     * @return list<array<string, mixed>>
     */
    private function statuses(array $ids, ?int $viewerId): array
    {
        $out = [];

        foreach ($ids as $id) {
            $status = $viewerId === null
                ? PublicContentService::status($id)
                : StatusService::get($id, false, false, $viewerId);

            if (! is_array($status) || ! isset($status['id'], $status['account']['id'])) {
                continue;
            }

            $out[] = $status;
        }

        return $viewerId === null ? $out : $this->withViewerState($out, $viewerId);
    }

    /**
     * @param  list<array<string, mixed>>  $statuses
     * @return list<array<string, mixed>>
     */
    private function withViewerState(array $statuses, int $viewerId): array
    {
        if ($statuses === []) {
            return [];
        }

        $ids = array_map(fn (array $status): int => (int) $status['id'], $statuses);

        $liked = DB::table('likes')->where('profile_id', $viewerId)->whereIn('status_id', $ids)->pluck('status_id')->map(fn ($id): int => (int) $id)->all();
        $shared = DB::table('statuses')->where('profile_id', $viewerId)->whereIn('reblog_of_id', $ids)->whereNull('deleted_at')->pluck('reblog_of_id')->map(fn ($id): int => (int) $id)->all();
        $saved = DB::table('bookmarks')->where('profile_id', $viewerId)->whereIn('status_id', $ids)->pluck('status_id')->map(fn ($id): int => (int) $id)->all();

        return array_map(function (array $status) use ($liked, $shared, $saved): array {
            $id = (int) $status['id'];
            $status['favourited'] = in_array($id, $liked, true);
            $status['reblogged'] = in_array($id, $shared, true);
            $status['bookmarked'] = in_array($id, $saved, true);

            return $status;
        }, $statuses);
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
