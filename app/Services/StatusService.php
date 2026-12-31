<?php

namespace App\Services;

use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Like;
use App\Models\Status;
use App\Services\Federation\GatedInteractionService;
use App\Services\Media\RemoteVideoPoster;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Transformer\Api\StatusStatelessTransformer;
use Illuminate\Support\Facades\Cache;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;

class StatusService
{
    const CACHE_KEY = 'pf:services:status:v1.1:';

    const MAX_PINNED = 3;

    public static function key($id, $publicOnly = true): string
    {
        $p = $publicOnly ? 'pub:' : 'all:';

        return self::CACHE_KEY.$p.$id;
    }

    public static function gatedKey($id): string
    {
        return self::CACHE_KEY.'gated:'.$id;
    }

    public static function circleKey($id): string
    {
        return self::CACHE_KEY.'circle:'.$id;
    }

    public static function get(
        $id,
        $publicOnly = true,
        $mastodonMode = false,
        $viewerProfileId = null
    ) {
        $res = Cache::remember(self::key($id, $publicOnly), 21600, function () use ($id, $publicOnly) {
            if ($publicOnly) {
                $status = Status::whereScope('public')->find($id);
            } else {
                $status = Status::whereIn('scope', [
                    'public',
                    'private',
                    'unlisted',
                    'group',
                ])->find($id);
            }

            return self::build($status);
        });

        if (! $res) {
            return null;
        }

        if (! empty($res['reblog']['protected_comments']['enabled'])
            && ! GatedInteractionService::showShare((int) $id, (int) $res['reblog']['id'], $viewerProfileId === null ? null : (int) $viewerProfileId)) {
            return null;
        }

        RemoteVideoPoster::retryMissing($res);

        if ($viewerProfileId !== null) {
            $ownerProfileId = $res['_pid'] ?? null;
            $visibility = $res['visibility'] ?? null;
            $addressee = $res['in_reply_to_account_id'] ?? null;

            $isAddressee = $visibility === 'private' &&
                $addressee &&
                (int) $addressee === (int) $viewerProfileId;

            if (! $isAddressee && ! self::isVisibleTo(
                $ownerProfileId,
                $visibility,
                $viewerProfileId
            )) {
                return null;
            }
        }

        return self::finish($res, $mastodonMode);
    }

    public static function getGated($id, $mastodonMode = false)
    {
        $res = Cache::remember(self::gatedKey($id), 21600, function () use ($id) {
            return self::build(Status::whereScope(GatedConversationService::SCOPE)->find($id));
        });

        return $res ? self::finish($res, $mastodonMode) : null;
    }

    public static function getMastodonGated($id)
    {
        return self::mastodon(self::getGated($id, true));
    }

    public static function getCircle($id, $mastodonMode = false)
    {
        $res = Cache::remember(self::circleKey($id), 21600, function () use ($id) {
            return self::build(Status::whereIn('scope', CircleService::SCOPES)->find($id));
        });

        return $res ? self::finish($res, $mastodonMode) : null;
    }

    public static function getMastodonCircle($id)
    {
        return self::mastodon(self::getCircle($id, true));
    }

    private static function build(?Status $status): ?array
    {
        if (! $status) {
            return null;
        }

        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);

        $resource = new Fractal\Resource\Item(
            $status,
            new StatusStatelessTransformer
        );

        $res = $fractal->createData($resource)->toArray();

        $res['_pid'] = isset($res['account'], $res['account']['id'])
            ? $res['account']['id']
            : null;

        if (isset($res['_pid'])) {
            unset($res['account']);
        }

        return $res;
    }

    private static function finish(array $res, $mastodonMode): array
    {
        if (isset($res['_pid'])) {
            $res['account'] = $mastodonMode === true
                ? AccountService::getMastodon($res['_pid'], true)
                : AccountService::get($res['_pid'], true);

            unset($res['_pid']);
        }

        if (! empty($res['protected_comments'])) {
            $res['protected_comments'] = GatedConversationService::summary($res['id']);
            $res['reply_count'] = self::recalculateReplyCount($res['id']);
        } elseif (GatedConversationService::isComment($res)) {
            $res['reply_count'] = self::recalculateReplyCount($res['id']);
        }

        $res = SensitiveProfileService::markStatus($res);
        $res = CameraService::apply($res, $mastodonMode !== true);

        // Legacy _pe clients that don't resolve `reblog` would render a boost
        // as an empty card, so lift the shared content up. Never touch
        // `account`: the top-level account is always the booster.
        if (
            ! $mastodonMode
            && request()->has('_pe')
            && ! request()->filled('include_reblogs')
            && ! empty($res['reblog'])
        ) {
            foreach (['content', 'content_text', 'emojis', 'media_attachments', 'sensitive', 'spoiler_text'] as $key) {
                if (array_key_exists($key, $res['reblog'])) {
                    $res[$key] = $res['reblog'][$key];
                }
            }
        }

        return $res;
    }

    public static function getMastodon(
        $id,
        $publicOnly = true,
        $viewerProfileId = null
    ) {
        return self::mastodon(self::get(
            $id,
            $publicOnly,
            true,
            $viewerProfileId
        ));
    }

    private static function mastodon(?array $status): ?array
    {
        if (! $status || ! isset($status['account'])) {
            return null;
        }

        $status['replies_count'] = $status['reply_count'];
        $status = RemoteVideoService::mastodon($status);

        if (config('exp.emc') == false) {
            return $status;
        }

        // The shared status nests under `reblog` and needs Mastodon field names too
        if (! empty($status['reblog'])) {
            if (isset($status['reblog']['account']['id'])) {
                $status['reblog']['account'] = AccountService::getMastodon(
                    $status['reblog']['account']['id'],
                    true
                );
            }

            $status['reblog']['replies_count'] = $status['reblog']['reply_count'] ?? 0;
            $status['reblog']['favourited'] = false;
            $status['reblog']['muted'] = false;
            $status['reblog']['reblogged'] = false;
        }

        unset(
            $status['_v'],
            $status['comments_disabled'],
            $status['content_text'],
            $status['gid'],
            $status['liked_by'],
            $status['local'],
            $status['parent'],
            $status['pf_type'],
            $status['place'],
            $status['replies'],
            $status['reply_count'],
            $status['shortcode'],
            $status['taggedPeople'],
            $status['thread'],
            $status['account']['header_bg'],
            $status['account']['is_admin'],
            $status['account']['last_fetched_at'],
            $status['account']['local'],
            $status['account']['location'],
            $status['account']['note_text'],
            $status['account']['pronouns'],
            $status['account']['website'],
            $status['media_attachments'],
        );

        $status['account']['avatar_static'] = $status['account']['avatar'];
        $status['account']['bot'] = false;
        $status['account']['emojis'] = $status['account']['emojis'] ?? [];
        $status['account']['fields'] = [];
        $status['account']['header'] = url('/storage/headers/missing.png');
        $status['account']['header_static'] = url('/storage/headers/missing.png');
        $status['account']['last_status_at'] = null;

        $status['media_attachments'] = array_values(
            MediaService::getMastodon($status['id'])
        );

        $status['favourited'] = false;
        $status['muted'] = false;
        $status['reblogged'] = false;

        return $status;
    }

    public static function canView(array $status, int $viewerProfileId): bool
    {
        $owner = (int) data_get($status, 'account.id');

        if ($owner === $viewerProfileId) {
            return true;
        }

        return ! UserFilterService::isBlockedBy($viewerProfileId, $owner)
            && ! self::behindPrivateAccount($status, $viewerProfileId);
    }

    public static function hiddenFrom(int|string $id, int $viewerProfileId): bool
    {
        $status = self::get($id, false);

        return $status !== null && ! self::canView($status, $viewerProfileId);
    }

    public static function behindPrivateAccount(array $status, int $viewerProfileId): bool
    {
        $reblog = $status['reblog'] ?? null;

        if (is_array($reblog) && isset($reblog['account']['id'])) {
            $reblog['account'] = AccountService::get($reblog['account']['id'], true);

            if (self::behindPrivateAccount($reblog, $viewerProfileId)) {
                return true;
            }
        }

        $owner = (int) data_get($status, 'account.id');

        return $owner !== $viewerProfileId
            && data_get($status, 'account.locked')
            && ! str_contains((string) data_get($status, 'account.acct'), '@')
            && ! FollowerService::follows((string) $viewerProfileId, (string) $owner);
    }

    /**
     * Determine whether a status with the given visibility can be
     * returned to a viewer.
     */
    public static function isVisibleTo(
        $ownerProfileId,
        $visibility,
        $viewerProfileId
    ) {
        if (! $ownerProfileId || ! $visibility || ! $viewerProfileId) {
            return false;
        }

        $ownerProfileId = (int) $ownerProfileId;
        $viewerProfileId = (int) $viewerProfileId;

        if ($ownerProfileId === $viewerProfileId) {
            return true;
        }

        switch ($visibility) {
            case 'public':
            case 'unlisted':
                return true;

            case 'private':
                return FollowerService::follows(
                    $viewerProfileId,
                    $ownerProfileId
                );

            case 'group':
            default:
                return false;
        }
    }

    public static function isReplyVisibleTo(
        $replyOwnerProfileId,
        $replyScope,
        $replyIsLocal,
        $parentOwnerProfileId,
        $parentScope,
        $viewerProfileId
    ): bool {
        if (! $replyOwnerProfileId || ! $viewerProfileId) {
            return false;
        }

        if (in_array($replyScope, ['public', 'unlisted'], true)) {
            return true;
        }

        if ($replyScope !== 'private') {
            return false;
        }

        $replyOwnerProfileId = (int) $replyOwnerProfileId;
        $viewerProfileId = (int) $viewerProfileId;

        if (
            $replyOwnerProfileId === $viewerProfileId ||
            (int) $parentOwnerProfileId === $viewerProfileId
        ) {
            return true;
        }

        if ($parentScope === 'private' && $replyIsLocal) {
            return true;
        }

        return (bool) FollowerService::follows(
            (string) $viewerProfileId,
            (string) $replyOwnerProfileId
        );
    }

    public static function clampReplyVisibility(
        $replyVisibility,
        $parentVisibility
    ): string {
        if ($parentVisibility === 'group') {
            return 'group';
        }

        $levels = [
            'private' => 0,
            'unlisted' => 1,
            'public' => 2,
        ];

        if (
            ! isset($levels[$replyVisibility]) ||
            ! isset($levels[$parentVisibility])
        ) {
            return 'private';
        }

        if ($levels[$replyVisibility] > $levels[$parentVisibility]) {
            return $parentVisibility;
        }

        return $replyVisibility;
    }

    public static function getState($id, $pid): array
    {
        $status = self::get($id, false);

        if (! $status || ! $pid) {
            return [
                'liked' => false,
                'shared' => false,
                'bookmarked' => false,
            ];
        }

        return [
            'liked' => LikeService::liked($pid, $id),
            'shared' => self::isShared($id, $pid),
            'bookmarked' => self::isBookmarked($id, $pid),
        ];
    }

    public static function getFull($id, $pid, $publicOnly = true)
    {
        $res = self::get($id, $publicOnly);
        if (! $res || ! isset($res['account']) || ! isset($res['account']['id'])) {
            return $res;
        }
        $res['relationship'] = RelationshipService::get($pid, $res['account']['id']);

        return $res;
    }

    public static function getDirectMessage($id)
    {
        $status = Status::whereScope('direct')->find($id);

        if (! $status) {
            return null;
        }

        return FractalService::item($status, new StatusStatelessTransformer);
    }

    public static function del($id, $purge = false)
    {
        if ($purge) {
            $status = self::get($id);
            if ($status && isset($status['account']) && isset($status['account']['id'])) {
                Cache::forget('profile:embed:'.$status['account']['id']);
            }
            Cache::forget('status:transformer:media:attachments:'.$id);
            MediaService::del($id);
            Cache::forget('pf:services:sh:id:'.$id);
            PublicTimelineService::rem($id);
            NetworkTimelineService::rem($id);
        }

        Cache::forget(self::key($id, false));
        Cache::forget(self::gatedKey($id));
        Cache::forget(self::circleKey($id));
        CameraService::forget($id);

        return Cache::forget(self::key($id));
    }

    public static function refresh($id)
    {
        Cache::forget(self::key($id, false));
        Cache::forget(self::key($id, true));
        Cache::forget(self::gatedKey($id));
        Cache::forget(self::circleKey($id));
        self::get($id, false);
        self::get($id, true);
    }

    public static function isShared($id, $pid = null)
    {
        return $pid ?
            ReblogService::get($pid, $id) :
            false;
    }

    public static function isBookmarked($id, $pid = null)
    {
        return $pid ?
            BookmarkService::get($pid, $id) :
            false;
    }

    public static function totalLocalStatuses()
    {
        return InstanceService::totalLocalStatuses();
    }

    public static function isPinned($id)
    {
        return Status::whereId($id)->whereNotNull('pinned_order')->exists();
    }

    public static function totalPins($pid)
    {
        return Status::whereProfileId($pid)->whereNotNull('pinned_order')->count();
    }

    public static function markPin($id): array
    {
        $status = Status::find($id);

        if (! $status) {
            return [
                'success' => false,
                'error' => 'Record not found',
            ];
        }

        if ($status->scope != 'public') {
            return [
                'success' => false,
                'error' => 'Validation failed: you can only pin public posts',
            ];
        }

        if (self::isPinned($id)) {
            return [
                'success' => false,
                'error' => 'This post is already pinned',
            ];
        }

        $totalPins = self::totalPins($status->profile_id);

        if ($totalPins >= self::MAX_PINNED) {
            return [
                'success' => false,
                'error' => 'Validation failed: You have already pinned the max number of posts',
            ];
        }

        $status->pinned_order = $totalPins + 1;
        $status->save();

        self::refresh($id);

        return [
            'success' => true,
            'error' => null,
        ];
    }

    public static function unmarkPin($id)
    {
        $status = Status::find($id);

        if (! $status || is_null($status->pinned_order)) {
            return false;
        }

        $removedOrder = $status->pinned_order;
        $profileId = $status->profile_id;

        $status->pinned_order = null;
        $status->save();

        Status::where('profile_id', $profileId)
            ->whereNotNull('pinned_order')
            ->where('pinned_order', '>', $removedOrder)
            ->orderBy('pinned_order', 'asc')
            ->chunk(10, function ($statuses) {
                foreach ($statuses as $s) {
                    $s->pinned_order = $s->pinned_order - 1;
                    $s->save();
                }
            });

        self::refresh($id);

        return true;
    }

    /**
     * Canonical source-of-truth like count for a status.
     */
    public static function recalculateLikeCount($id): int
    {
        return (int) Like::whereStatusId($id)->count();
    }

    /**
     * Canonical source-of-truth boost/reblog count for a status.
     */
    public static function recalculateReblogCount($id): int
    {
        return (int) Status::whereReblogOfId($id)->count();
    }

    /**
     * Canonical source-of-truth reply/comment count for a status.
     */
    public static function recalculateReplyCount($id): int
    {
        $visible = GatedComment::query()->where('state', GatedComment::STATE_ADMITTED)
            ->whereNotNull('verified_at')
            ->where(fn ($q) => $q->where('verified_at', '>=', now()->subHour())
                ->orWhereIn('conversation_id', GatedConversation::query()->select('id')->whereNull('container_url')))
            ->select('status_id');

        $replies = Status::whereInReplyToId($id);
        if (GatedConversationService::isProtected($id) || GatedConversationService::comment($id) !== null) {
            return $replies->where('scope', GatedConversationService::SCOPE)->whereIn('id', $visible)->count();
        }

        return $replies->where(fn ($q) => $q->whereNull('scope')->orWhere('scope', '!=', GatedConversationService::SCOPE))->count();
    }

    /**
     * Reconcile a status's cached count columns (likes_count, reblogs_count,
     * reply_count) against source-of-truth tables. Only writes and busts the
     * cache when a column actually drifted.
     *
     * @param  array<int, string>  $only  Restrict to a subset of
     *                                    ['likes','boosts','comments'].
     * @return array<string, array{cached:int,live:int,drifted:bool}>
     *                                                                Per-metric before/after summary.
     */
    public static function reconcileStatusCounts($status, array $only = ['likes', 'boosts', 'comments']): array
    {
        if (! $status instanceof Status) {
            $status = Status::find($status);
        }

        if (! $status) {
            return [];
        }

        $summary = [];
        $changed = false;

        if (in_array('likes', $only, true)) {
            $cached = (int) $status->likes_count;
            $live = self::recalculateLikeCount($status->id);
            $drift = $cached !== $live;
            if ($drift) {
                $status->likes_count = $live;
                $changed = true;
            }
            $summary['likes'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if (in_array('boosts', $only, true)) {
            $cached = (int) $status->reblogs_count;
            $live = self::recalculateReblogCount($status->id);
            $drift = $cached !== $live;
            if ($drift) {
                $status->reblogs_count = $live;
                $changed = true;
            }
            $summary['boosts'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if (in_array('comments', $only, true)) {
            $cached = (int) $status->reply_count;
            $live = self::recalculateReplyCount($status->id);
            $drift = $cached !== $live;
            if ($drift) {
                $status->reply_count = $live;
                $changed = true;
            }
            $summary['comments'] = ['cached' => $cached, 'live' => $live, 'drifted' => $drift];
        }

        if ($changed) {
            $status->save();
            self::del($status->id, true);
        }

        return $summary;
    }
}
