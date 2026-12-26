<?php

namespace App\Services;

use App\Jobs\CommentPipeline\CommentPipeline;
use App\Jobs\Federation\RelayGatedComment;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Jobs\StatusPipeline\StatusEntityLexer;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\Follower;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\GatedFederationService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class GatedConversationService
{
    public const SCOPE = 'gated';

    public const VISIBILITY = 'direct';

    public const OBJECT_TYPE = 'GatedNote';

    public const CACHE_KEY = 'pf:gated:conversation:v1:';

    public const COMMENT_KEY = 'pf:gated:comment:v2:';

    public const REACH_KEY = 'pf:gated:reach:v1:';

    public const CACHE_TTL = 86400;

    public const MISS_TTL = 900;

    public const REACH_TTL = 3600;

    public const ROOT_SCOPES = ['public', 'unlisted'];

    public const SETTABLE_POLICIES = ['anyone', 'followers', 'following', 'mentioned'];

    public const YES = 'yes';

    public const ASK = 'ask';

    public const NO = 'no';

    public const NEW_ACCOUNT_DAYS = 7;

    public const REQUESTS_PER_HOUR = 30;

    public const PENDING_PER_COMMENTER = 3;

    public const REQUEST_ACTION = 'comment_request';

    public const APPROVED_ACTION = 'comment_approved';

    public static function enabled(): bool
    {
        return (bool) config('federation.protected_comments.enabled');
    }

    public static function get(int|string|null $statusId): ?array
    {
        $id = self::id($statusId);

        if ($id === null) {
            return null;
        }

        $value = Cache::get(self::CACHE_KEY.$id);

        if ($value === null) {
            $conversation = GatedConversation::query()->where('status_id', $id)->first();
            $value = $conversation ? self::present($conversation) : false;

            Cache::put(self::CACHE_KEY.$id, $value, $conversation ? self::CACHE_TTL : self::MISS_TTL);
        }

        return is_array($value) ? $value : null;
    }

    public static function isProtected(int|string|null $statusId): bool
    {
        return self::get($statusId) !== null;
    }

    public static function isComment(Status|array|null $status): bool
    {
        if ($status instanceof Status) {
            return $status->scope === self::SCOPE;
        }

        return is_array($status)
            && (($status['visibility'] ?? null) === self::SCOPE || ($status['scope'] ?? null) === self::SCOPE);
    }

    public static function isGated(Status|array|null $status): bool
    {
        if (! $status) {
            return false;
        }

        if (self::isComment($status)) {
            return true;
        }

        return self::isProtected($status instanceof Status ? $status->id : ($status['id'] ?? null));
    }

    public static function isGatedUrl(mixed $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        return self::isGated(Helpers::findExistingStatus($url));
    }

    public static function isGatedType(mixed $type): bool
    {
        return in_array(self::OBJECT_TYPE, is_array($type) ? $type : [$type], true);
    }

    public static function forget(int|string|null $statusId): void
    {
        $id = self::id($statusId);

        if ($id !== null) {
            Cache::forget(self::CACHE_KEY.$id);
        }
    }

    public static function present(GatedConversation $conversation): array
    {
        return [
            'id' => (int) $conversation->id,
            'status_id' => (int) $conversation->status_id,
            'profile_id' => (int) $conversation->profile_id,
            'circle_id' => $conversation->circle_id,
            'container_url' => $conversation->container_url,
            'policy' => $conversation->policyName(),
            'hide_new_accounts' => (bool) $conversation->hide_new_accounts,
            'locked' => $conversation->isLocked(),
            'comments_count' => (int) $conversation->comments_count,
        ];
    }

    public static function summary(int|string|null $statusId): ?array
    {
        $id = self::id($statusId);
        $conversation = $id === null ? null : GatedConversation::query()->where('status_id', $id)->first();

        if (! $conversation) {
            return null;
        }

        return [
            'enabled' => true,
            'policy' => $conversation->policyName(),
            'locked' => $conversation->isLocked(),
            'comments_count' => (int) $conversation->comments_count,
        ];
    }

    public static function comment(int|string|null $statusId): ?array
    {
        $id = self::id($statusId);

        if ($id === null) {
            return null;
        }

        $value = Cache::get(self::COMMENT_KEY.$id);

        if ($value === null) {
            $comment = GatedComment::query()->where('status_id', $id)->first();
            $conversation = $comment ? GatedConversation::query()->find($comment->conversation_id) : null;

            $value = $comment && $conversation ? [
                'id' => (int) $comment->id,
                'conversation_id' => (int) $conversation->id,
                'root_id' => (int) $conversation->status_id,
                'owner_id' => (int) $conversation->profile_id,
                'profile_id' => (int) $comment->profile_id,
                'state' => $comment->stateName(),
                'decided_at' => $comment->decided_at?->toIso8601String(),
            ] : false;

            Cache::put(self::COMMENT_KEY.$id, $value, is_array($value) ? self::CACHE_TTL : self::MISS_TTL);
        }

        return is_array($value) ? $value : null;
    }

    public static function forgetComment(int|string|null $statusId): void
    {
        $id = self::id($statusId);

        if ($id !== null) {
            Cache::forget(self::COMMENT_KEY.$id);
            StatusService::del($id);
        }
    }

    public static function isAdmittedComment(int|string|null $statusId): bool
    {
        return (self::comment($statusId)['state'] ?? null) === 'admitted';
    }

    public static function inRemoteConversation(Status $status): bool
    {
        $conversation = self::conversationFor($status);

        return $conversation !== null && $conversation['container_url'] !== null;
    }

    public static function conversationFor(Status|array|null $status): ?array
    {
        if (! $status) {
            return null;
        }

        $id = $status instanceof Status ? $status->id : ($status['id'] ?? null);

        if (self::isComment($status)) {
            $comment = self::comment($id);

            return $comment ? self::get($comment['root_id']) : null;
        }

        return self::get($id);
    }

    public static function protect(Status $root, string $policy, bool $hideNewAccounts, bool $locked, ?int $circleId = null): GatedConversation
    {
        $conversation = GatedConversation::create([
            'status_id' => $root->id,
            'profile_id' => $root->profile_id,
            'circle_id' => $circleId,
            'reply_policy' => GatedConversation::POLICIES[$policy] ?? GatedConversation::POLICY_FOLLOWERS,
            'hide_new_accounts' => $hideNewAccounts,
            'locked_at' => $locked ? now() : null,
        ]);

        StatusService::del($root->id);

        return $conversation;
    }

    public static function updateSettings(GatedConversation $conversation, array $changes): GatedConversation
    {
        if (isset($changes['policy']) && in_array($changes['policy'], self::SETTABLE_POLICIES, true) && ! $conversation->circle_id) {
            $conversation->reply_policy = GatedConversation::POLICIES[$changes['policy']];
        }

        if (array_key_exists('locked', $changes)) {
            $conversation->locked_at = $changes['locked'] ? ($conversation->locked_at ?? now()) : null;

            if (! $changes['locked']) {
                Status::query()->whereKey($conversation->status_id)->where('comments_disabled', true)->update(['comments_disabled' => false]);
            }
        }

        if (array_key_exists('hide_new_accounts', $changes)) {
            $conversation->hide_new_accounts = (bool) $changes['hide_new_accounts'];
        }

        $conversation->save();

        StatusService::del($conversation->status_id);

        $root = Status::query()->find($conversation->status_id);

        if ($root) {
            GatedFederationService::deliverUpdate($root);
        }

        return $conversation;
    }

    public static function decide(array $conversation, Profile $profile, ?Status $root = null): array
    {
        $ownerId = $conversation['profile_id'];

        if ((int) $profile->id === $ownerId) {
            return ['decision' => self::YES, 'message' => null];
        }

        $root ??= Status::query()->find($conversation['status_id']);

        if (! $root || $conversation['locked'] || $root->comments_disabled) {
            return ['decision' => self::NO, 'message' => 'Comments are locked on this post.'];
        }

        if (self::blocked($conversation, $profile)) {
            return ['decision' => self::NO, 'message' => 'You can\'t comment on this post.'];
        }

        $automatic = match ($conversation['policy']) {
            'followers' => FollowerService::follows($profile->id, $ownerId),
            'following' => FollowerService::follows($ownerId, $profile->id),
            'mentioned' => self::mentioned($conversation['status_id'], $profile->id),
            'circle' => CircleService::isMember($conversation['circle_id'], $profile->id),
            'open' => true,
            default => false,
        };

        if (! $automatic && $conversation['policy'] === 'circle') {
            return ['decision' => self::NO, 'message' => 'Only people in the circle can comment on this post.'];
        }

        if (! $automatic && $conversation['policy'] === 'mentioned') {
            return ['decision' => self::NO, 'message' => 'Only people picked by the author can comment on this post.'];
        }

        if ($automatic && $conversation['hide_new_accounts'] && self::isNewAccount($profile)) {
            $automatic = false;
        }

        return ['decision' => $automatic ? self::YES : self::ASK, 'message' => null];
    }

    public static function canComment(array $conversation, ?Profile $profile): string
    {
        if (! $profile) {
            return self::NO;
        }

        $decision = self::decide($conversation, $profile)['decision'];

        if ($decision === self::ASK && ! self::allowsRequest($conversation, $profile)) {
            return self::NO;
        }

        return $decision;
    }

    public static function allowsRequest(array $conversation, Profile $profile): bool
    {
        $pending = GatedComment::query()
            ->where('conversation_id', $conversation['id'])
            ->where('profile_id', $profile->id)
            ->where('state', GatedComment::STATE_PENDING)
            ->count();

        return $pending < self::PENDING_PER_COMMENTER
            && ! RateLimiter::tooManyAttempts(self::requestLimitKey($profile->id), self::REQUESTS_PER_HOUR);
    }

    public static function record(array $conversation, Status $parent, Status $comment, string $decision, array $attributes = []): GatedComment
    {
        $remoteRoot = $conversation['container_url'] !== null;
        $local = (bool) ($comment->local ?? $comment->uri === null);
        $admitted = $decision === self::YES && ! ($remoteRoot && $local);

        $gated = GatedComment::create([
            'conversation_id' => $conversation['id'],
            'status_id' => $comment->id,
            'object_url' => $comment->url(),
            'profile_id' => $comment->profile_id,
            'parent_url' => (int) $parent->id === $conversation['status_id'] ? null : ($parent->object_url ?: $parent->url()),
            'state' => $admitted ? GatedComment::STATE_ADMITTED : GatedComment::STATE_PENDING,
            'decided_at' => $admitted ? now() : null,
            ...$attributes,
        ]);

        if ($admitted) {
            self::countAdmitted($conversation);
            CommentPipeline::dispatch($parent, $comment);

            return $gated;
        }

        RateLimiter::increment(self::requestLimitKey($comment->profile_id), 3600);

        if ($remoteRoot) {
            return $gated;
        }

        NotificationService::firstOrCreateNotification(
            $conversation['profile_id'],
            (int) $comment->profile_id,
            self::REQUEST_ACTION,
            $conversation['status_id'],
            Status::class
        );

        return $gated;
    }

    public static function approve(GatedComment $gated, Profile $by): bool
    {
        $comment = Status::query()->whereScope(self::SCOPE)->find($gated->status_id);
        $conversation = GatedConversation::query()->find($gated->conversation_id);

        if (! $gated->isPending() || ! $comment || ! $conversation) {
            return false;
        }

        $gated->update([
            'state' => GatedComment::STATE_ADMITTED,
            'decided_at' => now(),
            'decided_by' => $by->id,
        ]);

        $summary = self::present($conversation);
        self::clearRequest($summary, (int) $gated->profile_id);
        self::countAdmitted($summary);

        $parent = Status::query()->find($comment->in_reply_to_id);

        if ($parent) {
            Status::whereKey($parent->id)->update(['reply_count' => DB::raw('COALESCE(reply_count, 0) + 1')]);
            StatusService::del($parent->id);

            if ((int) $parent->id !== $summary['status_id'] && $parent->local && ! in_array((int) $parent->profile_id, [(int) $by->id, (int) $comment->profile_id], true)) {
                NotificationService::createNotification((int) $parent->profile_id, (int) $comment->profile_id, 'comment', (int) $comment->id, Status::class);
            }
        }

        if ($comment->local && (int) $comment->profile_id !== (int) $by->id) {
            NotificationService::firstOrCreateNotification(
                (int) $comment->profile_id,
                (int) $by->id,
                self::APPROVED_ACTION,
                $summary['status_id'],
                Status::class
            );
        }

        if ($comment->local) {
            Bus::chain([new StatusEntityLexer($comment), new RelayGatedComment((int) $gated->id)])->dispatch();

            return true;
        }

        StatusTagsPipeline::dispatch($gated->payload ?? [], $comment);
        GatedFederationService::accept($gated);
        GatedFederationService::relayAdd($gated, $comment);

        return true;
    }

    public static function decline(GatedComment $gated, Profile $by): bool
    {
        if (! $gated->isPending()) {
            return false;
        }

        $gated->update([
            'state' => GatedComment::STATE_DECLINED,
            'decided_at' => now(),
            'decided_by' => $by->id,
            'payload' => null,
        ]);

        $conversation = self::conversationById((int) $gated->conversation_id);

        if ($conversation) {
            self::clearRequest($conversation, (int) $gated->profile_id);
        }

        $commenter = Profile::query()->find($gated->profile_id);

        if ($commenter && $commenter->domain !== null) {
            $owner = $conversation ? Profile::query()->find($conversation['profile_id']) : null;

            if ($owner && $gated->request_url && ! self::blocked($conversation, $commenter)) {
                GatedFederationService::reject($gated->request_url, $owner, $commenter);
            }

            self::dropRemoteCopy($gated);
        }

        return true;
    }

    public static function remove(GatedComment $gated, Profile $by): bool
    {
        if ($gated->isPending()) {
            return self::decline($gated, $by);
        }

        if (! $gated->isAdmitted()) {
            return false;
        }

        $gated->update([
            'state' => GatedComment::STATE_REMOVED,
            'decided_at' => now(),
            'decided_by' => $by->id,
            'payload' => null,
        ]);

        $conversation = self::conversationById((int) $gated->conversation_id);

        if ($conversation) {
            self::uncountAdmitted($conversation);
        }

        $comment = Status::query()->find($gated->status_id);

        if ($comment && $comment->in_reply_to_id) {
            Status::whereKey($comment->in_reply_to_id)->where('reply_count', '>', 0)->decrement('reply_count');
            StatusService::del($comment->in_reply_to_id);
        }

        if ($comment) {
            self::dropNotifications((int) $comment->id);
        }

        GatedFederationService::relayRemove($gated, $comment);

        if ($comment && ! $comment->local) {
            self::dropRemoteCopy($gated, $comment);
        }

        return true;
    }

    public static function withdrawn(Status $status): bool
    {
        $gated = GatedComment::query()->where('status_id', $status->id)->first();

        if (! $gated) {
            return false;
        }

        $wasAdmitted = $gated->isAdmitted();
        $wasPending = $gated->isPending();

        $gated->update([
            'state' => $wasAdmitted || $wasPending ? GatedComment::STATE_WITHDRAWN : $gated->state,
            'payload' => null,
        ]);

        $conversation = self::conversationById((int) $gated->conversation_id);

        if ($conversation && $wasAdmitted) {
            self::uncountAdmitted($conversation);
            GatedFederationService::relayRemove($gated, $status);
        }

        if ($conversation && $wasPending) {
            self::clearRequest($conversation, (int) $gated->profile_id);
        }

        if (self::authorGone((int) $gated->profile_id)) {
            $gated->delete();
            self::forgetComment($status->id);
        }

        return $wasAdmitted;
    }

    public static function purgeProfile(int $profileId): void
    {
        GatedBlock::query()
            ->where('owner_profile_id', $profileId)
            ->orWhere('target_profile_id', $profileId)
            ->delete();

        GatedComment::query()
            ->where('profile_id', $profileId)
            ->whereIn('state', [GatedComment::STATE_DECLINED, GatedComment::STATE_REMOVED, GatedComment::STATE_WITHDRAWN])
            ->get()
            ->each(function (GatedComment $gated) {
                $gated->delete();
                self::forgetComment($gated->status_id);
            });
    }

    public static function rootDeleted(Status $root): void
    {
        $conversation = GatedConversation::query()->where('status_id', $root->id)->first();

        if (! $conversation) {
            return;
        }

        $ids = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->whereNotNull('status_id')
            ->pluck('status_id')
            ->all();

        GatedComment::query()->where('conversation_id', $conversation->id)->get()->each->delete();
        GatedBlock::query()->where('conversation_id', $conversation->id)->delete();
        $conversation->delete();

        foreach (array_chunk($ids, 200) as $chunk) {
            Status::query()->whereIn('id', $chunk)->get()->each(fn (Status $comment) => $comment->local
                ? StatusDelete::dispatch($comment)
                : RemoteStatusDelete::dispatch($comment)->onQueue('delete'));
        }
    }

    public static function blocked(array $conversation, Profile $profile): bool
    {
        $ownerId = $conversation['profile_id'];

        if (in_array($profile->id, (array) UserFilterService::blocks($ownerId))) {
            return true;
        }

        if ($profile->domain && AccountService::blocksDomain($ownerId, $profile->domain)) {
            return true;
        }

        return GatedBlock::query()
            ->where('owner_profile_id', $ownerId)
            ->where(fn ($query) => $query->whereNull('conversation_id')->orWhere('conversation_id', $conversation['id']))
            ->where(function ($query) use ($profile) {
                $query->where('target_profile_id', $profile->id);

                if ($profile->domain) {
                    $query->orWhere('target_domain', strtolower($profile->domain));
                }
            })
            ->exists();
    }

    public static function block(Profile $owner, ?GatedConversation $conversation, ?Profile $target, ?string $domain): GatedBlock
    {
        $block = GatedBlock::query()->firstOrCreate([
            'owner_profile_id' => $owner->id,
            'conversation_id' => $conversation?->id,
            'target_profile_id' => $target?->id,
            'target_domain' => $domain !== null ? strtolower($domain) : null,
        ]);

        GatedComment::query()
            ->whereIn('conversation_id', $conversation
                ? [$conversation->id]
                : GatedConversation::query()->where('profile_id', $owner->id)->select('id'))
            ->whereIn('state', [GatedComment::STATE_PENDING, GatedComment::STATE_ADMITTED])
            ->when($target, fn ($query) => $query->where('profile_id', $target->id))
            ->when($domain !== null, fn ($query) => $query->whereIn('profile_id', Profile::query()->where('domain', strtolower((string) $domain))->select('id')))
            ->get()
            ->each(fn (GatedComment $gated) => self::remove($gated, $owner));

        return $block;
    }

    public static function pendingCount(int $conversationId): int
    {
        return GatedComment::query()
            ->where('conversation_id', $conversationId)
            ->where('state', GatedComment::STATE_PENDING)
            ->count();
    }

    public static function viewableComment(int|string $statusId, ?int $viewerId, bool $mastodon = false): ?array
    {
        $info = self::comment($statusId);

        if (! $info) {
            return null;
        }

        $mine = $viewerId !== null && $viewerId === $info['profile_id'];
        $owner = $viewerId !== null && $viewerId === $info['owner_id'];

        if ($info['state'] !== 'admitted' && ! $mine && ! ($owner && $info['state'] === 'pending')) {
            return null;
        }

        $root = self::viewableRoot($info['root_id'], $viewerId);

        if (! is_array($root)) {
            return null;
        }

        $entity = $mastodon ? StatusService::getMastodonGated($statusId) : StatusService::getGated($statusId);

        return is_array($entity) ? self::presentComment($entity, $root['visibility'], $info) : null;
    }

    public static function viewableRoot(int|string $rootId, ?int $viewerId): ?array
    {
        $root = $viewerId !== null
            ? StatusService::get($rootId, false, false, $viewerId)
            : PublicContentService::status($rootId, false);

        if (is_array($root) && in_array($root['visibility'] ?? null, self::ROOT_SCOPES, true)) {
            return $root;
        }

        return $root === null ? CircleService::viewable($rootId, $viewerId) : null;
    }

    public static function isRootScope(mixed $scope): bool
    {
        return in_array($scope, self::ROOT_SCOPES, true) || CircleService::isScope($scope);
    }

    public static function rootVisibleTo(Status $root, int $profileId): bool
    {
        if (CircleService::isScope($root->scope)) {
            return CircleService::viewable($root->id, $profileId) !== null;
        }

        return StatusService::isVisibleTo($root->profile_id, $root->scope, $profileId);
    }

    public static function admittedComment(int|string $statusId, bool $mastodon = false): ?array
    {
        $info = self::comment($statusId);

        return $info !== null && $info['state'] === 'admitted'
            ? self::viewableComment($statusId, $info['owner_id'], $mastodon)
            : null;
    }

    public static function presentComment(array $entity, string $visibility, array $info): array
    {
        $entity['visibility'] = $visibility;

        if ($info['state'] !== 'admitted') {
            $entity['comment_state'] = $info['state'];
            $entity['comment_state_at'] = $info['state'] === 'pending' ? null : ($info['decided_at'] ?? null);
        }

        return $entity;
    }

    public static function listable(int|string $statusId, ?int $viewerId): bool
    {
        $info = self::comment($statusId);

        return $info !== null && ($info['state'] === 'admitted' || ($viewerId !== null && $viewerId === $info['profile_id']));
    }

    public static function reach(Profile $profile): array
    {
        return Cache::remember(self::REACH_KEY.$profile->id, self::REACH_TTL, function () use ($profile) {
            $rows = Follower::query()
                ->join('profiles', 'profiles.id', '=', 'followers.profile_id')
                ->where('followers.following_id', $profile->id)
                ->whereNull('profiles.deleted_at')
                ->selectRaw('profiles.domain as domain, count(*) as total')
                ->groupBy('profiles.domain')
                ->get();

            $followers = 0;
            $reachable = 0;

            foreach ($rows as $row) {
                $total = (int) $row->getAttribute('total');
                $domain = $row->getAttribute('domain');
                $followers += $total;

                if ($domain === null || CapabilityService::supportsGatedConversations($domain)) {
                    $reachable += $total;
                }
            }

            return ['followers' => $followers, 'reachable' => $reachable];
        });
    }

    private static function dropRemoteCopy(GatedComment $gated, ?Status $comment = null): void
    {
        $comment ??= $gated->status_id ? Status::query()->find($gated->status_id) : null;

        if (! $comment || $comment->local) {
            return;
        }

        $gated->forceFill(['status_id' => null])->saveQuietly();
        self::forgetComment($comment->id);

        RemoteStatusDelete::dispatch($comment)->onQueue('delete');
    }

    private static function conversationById(int $id): ?array
    {
        $conversation = GatedConversation::query()->find($id);

        return $conversation ? self::present($conversation) : null;
    }

    private static function countAdmitted(array $conversation): void
    {
        GatedConversation::query()->whereKey($conversation['id'])->increment('comments_count');
        self::forget($conversation['status_id']);
        StatusService::del($conversation['status_id']);
    }

    private static function authorGone(int $profileId): bool
    {
        $profile = Profile::withTrashed()->find($profileId);

        return ! $profile || $profile->trashed() || $profile->status === 'delete';
    }

    private static function uncountAdmitted(array $conversation): void
    {
        GatedConversation::query()->whereKey($conversation['id'])->where('comments_count', '>', 0)->decrement('comments_count');
        self::forget($conversation['status_id']);
        StatusService::del($conversation['status_id']);
    }

    private static function clearRequest(array $conversation, int $profileId): void
    {
        $stillPending = GatedComment::query()
            ->where('conversation_id', $conversation['id'])
            ->where('profile_id', $profileId)
            ->where('state', GatedComment::STATE_PENDING)
            ->exists();

        if ($stillPending) {
            return;
        }

        Notification::query()
            ->where('profile_id', $conversation['profile_id'])
            ->where('actor_id', $profileId)
            ->where('action', self::REQUEST_ACTION)
            ->where('item_id', $conversation['status_id'])
            ->whereIn('item_type', ['App\Status', Status::class])
            ->cursor()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->forceDeleteQuietly();
            });
    }

    private static function dropNotifications(int $statusId): void
    {
        Notification::query()
            ->where('item_id', $statusId)
            ->whereIn('item_type', ['App\Status', Status::class])
            ->cursor()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->forceDeleteQuietly();
            });
    }

    private static function mentioned(int $statusId, int $profileId): bool
    {
        return Mention::query()->where('status_id', $statusId)->where('profile_id', $profileId)->exists();
    }

    private static function isNewAccount(Profile $profile): bool
    {
        return $profile->created_at === null || $profile->created_at->gt(now()->subDays(self::NEW_ACCOUNT_DAYS));
    }

    private static function requestLimitKey(int|string $profileId): string
    {
        return 'pf:gated:requests:'.$profileId;
    }

    private static function id(int|string|null $statusId): ?int
    {
        if (is_int($statusId)) {
            return $statusId > 0 ? $statusId : null;
        }

        return is_string($statusId) && ctype_digit($statusId) && $statusId !== '0' ? (int) $statusId : null;
    }
}
