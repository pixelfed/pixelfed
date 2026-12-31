<?php

namespace App\Services;

use App\Federation\Handlers\GatedConversationHandler;
use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\CommentPipeline\CommentPipeline;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Jobs\StatusPipeline\StatusEntityLexer;
use App\Jobs\StatusPipeline\StatusRemoteUpdatePipeline;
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
use App\Services\Federation\GatedProofService;
use App\Services\Federation\GatedRemoteService;
use App\Services\Status\ReplyCleanupService;
use App\Services\Status\StatusEntityReconciler;
use App\Services\Status\UpdateStatusService;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class GatedConversationService
{
    public const SCOPE = 'gated';

    public const VISIBILITY = 'direct';

    public const OBJECT_TYPE = 'GatedNote';

    public const CACHE_KEY = 'pf:gated:conversation:v2:';

    public const COMMENT_KEY = 'pf:gated:comment:v3:';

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

        if (is_array($value) && $value['container_url'] !== null) {
            $value['comments_count'] = self::freshCount($value['id']);
        }

        return is_array($value) ? $value : null;
    }

    private static function freshCount(int $id): int
    {
        return GatedComment::query()->where('conversation_id', $id)
            ->where('state', GatedComment::STATE_ADMITTED)
            ->where('verified_at', '>=', now()->subHour())->count();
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
            'has_policy' => isset($conversation->audience['interactionPolicy']),
            'hide_new_accounts' => (bool) $conversation->hide_new_accounts,
            'locked' => $conversation->isLocked(),
            'comments_count' => $conversation->isLocal() && $conversation->comments_count > 0
                ? self::visibleCount($conversation) : (int) $conversation->comments_count,
        ];
    }

    private static function visibleCount(GatedConversation $conversation): int
    {
        if (! $conversation->isLocal()) {
            return self::freshCount($conversation->id);
        }

        return $conversation->comments()->where('state', GatedComment::STATE_ADMITTED)
            ->whereNotNull('verified_at')->count();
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
            'comments_count' => self::visibleCount($conversation),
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
                'signed' => $comment->hasSignedRevision(),
                'expires' => $conversation->isLocal() ? null : ($comment->verified_at?->getTimestamp() ?? 0) + 3600,
                'decided_at' => $comment->decided_at?->toIso8601String(),
            ] : false;

            Cache::put(self::COMMENT_KEY.$id, $value, is_array($value) ? self::CACHE_TTL : self::MISS_TTL);
        }

        if (is_array($value) && in_array($value['state'], ['admitted', 'pending'], true)) {
            if ($value['state'] === 'admitted' && $value['expires'] !== null && $value['expires'] < now()->getTimestamp()) {
                GatedRemoteService::touch($value['root_id']);

                return null;
            }

            if (! $value['signed']) {
                return null;
            }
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

        if (! self::rootVisibleTo($root, (int) $profile->id)) {
            return ['decision' => self::NO, 'message' => 'You cannot see this post.'];
        }

        if ($conversation['container_url'] !== null && ! empty($conversation['has_policy'])) {
            $decision = GatedRemoteService::decision($conversation, $profile);

            return ['decision' => $decision, 'message' => $decision === self::NO ? 'You cannot comment on this post.' : null];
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
            ->whereNotNull('verified_at')->count();

        return $pending < self::PENDING_PER_COMMENTER
            && ! RateLimiter::tooManyAttempts(self::requestLimitKey($profile->id), self::REQUESTS_PER_HOUR);
    }

    public static function record(array $conversation, Status $parent, Status $comment, string $decision, array $attributes = []): GatedComment
    {
        if ($comment->local === null) {
            $comment->refresh();
        }

        return DB::transaction(function () use ($conversation, $parent, $comment, $decision, $attributes) {
            $model = GatedConversation::query()->lockForUpdate()->findOrFail($conversation['id']);
            $root = $model->status;
            $summary = self::present($model);

            if ($comment->local) {
                abort_unless($root && ($parent->id === $root->id || $model->comments()
                    ->where('status_id', $parent->id)->where('state', GatedComment::STATE_ADMITTED)
                    ->whereNotNull('verified_at')->when(! $model->isLocal(), fn ($q) => $q->where('verified_at', '>=', now()->subHour()))->exists()), 409);
                $decision = self::decide($summary, $comment->profile, $root)['decision'];
                abort_if($decision === self::NO || ($decision === self::ASK && ! self::allowsRequest($summary, $comment->profile)), 403);
            }

            $gated = GatedComment::create([
                'conversation_id' => $model->id,
                'status_id' => $comment->id,
                'object_url' => $comment->object_url ?: $comment->url(),
                'profile_id' => $comment->profile_id,
                'parent_url' => $parent->id === $root->id ? null : ($parent->object_url ?: $parent->url()),
                'state' => GatedComment::STATE_PENDING,
                'comment_revision' => 1,
                'conversation_sequence' => 0,
                ...$attributes,
            ]);

            if ($comment->local) {
                StatusEntityReconciler::reconcile($comment);
                GatedFederationService::commentObject($comment, $root, $gated, $model);
            }

            if (! $gated->hasSignedRevision()) {
                throw new \LogicException('Missing verified gated comment.');
            }

            if ($decision === self::YES && ($model->isLocal() || ! $comment->local)) {
                self::admit($model, $gated, $comment);
            } else {
                self::requestDecision($model, $gated);
            }

            return $gated;
        });
    }

    private static function requestDecision(GatedConversation $model, GatedComment $gated): void
    {
        RateLimiter::increment(self::requestLimitKey($gated->profile_id), 3600);

        if ($model->isLocal()) {
            NotificationService::firstOrCreateNotification(
                $model->profile_id, $gated->profile_id, self::REQUEST_ACTION, $model->status_id, Status::class
            );
        }
    }

    private static function advance(GatedConversation $model, GatedComment $gated): void
    {
        if (! $model->isLocal()) {
            return;
        }

        $model->conversation_sequence = (int) $model->conversation_sequence + 1;
        $model->save();
        $gated->conversation_sequence = $model->conversation_sequence;
        $gated->event_at = now();
    }

    private static function admit(GatedConversation $model, GatedComment $gated, Status $comment, ?Profile $by = null): void
    {
        self::advance($model, $gated);
        $gated->update([
            'state' => GatedComment::STATE_ADMITTED,
            'decided_at' => now(),
            'decided_by' => $by?->id,
            'authorization_url' => $model->isLocal() ? GatedFederationService::stampUrl($gated, $model->profile) : $gated->authorization_url,
        ]);

        $summary = self::present($model);
        self::clearRequest($summary, (int) $gated->profile_id);
        self::countAdmitted($summary);
        $parent = Status::query()->find($comment->in_reply_to_id);

        if ($parent) {
            Status::whereKey($parent->id)->update(['reply_count' => DB::raw('COALESCE(reply_count, 0) + 1')]);
            StatusService::del($parent->id);
            CommentPipeline::dispatch($parent, $comment)->afterCommit();
        }

        if ($by && $comment->local && (int) $comment->profile_id !== (int) $by->id) {
            NotificationService::firstOrCreateNotification(
                (int) $comment->profile_id, (int) $by->id, self::APPROVED_ACTION, $summary['status_id'], Status::class
            );
        }

        if (! $comment->local) {
            StatusTagsPipeline::dispatch($gated->payload, $comment)->afterCommit();
        } elseif ($by || $gated->comment_revision > 1) {
            StatusEntityLexer::dispatch($comment)->afterCommit();
        }

        if ($model->isLocal() && ! $comment->local_only && (! $comment->local || $by || $gated->comment_revision > 1)) {
            GatedFederationService::accept($gated);
            DB::afterCommit(fn () => GatedFederationService::relayAdd($gated, $comment));
        }
    }

    private static function locked(GatedComment $gated, Closure $action): bool
    {
        return DB::transaction(function () use ($gated, $action) {
            $model = GatedConversation::query()->lockForUpdate()->find($gated->conversation_id);
            $current = GatedComment::query()->lockForUpdate()->find($gated->id);
            if (! $model || ! $current || $current->conversation_id !== $model->id
                || $current->comment_revision !== $gated->comment_revision || $current->state !== $gated->state) {
                return false;
            }

            $result = $action($model, $current);
            if ($result) {
                $gated->setRawAttributes($current->getAttributes(), true);
                DB::afterCommit(function () use ($model, $gated) {
                    self::forget($model->status_id);
                    self::forgetComment($gated->status_id);
                });
            }

            return $result;
        });
    }

    public static function approve(GatedComment $gated, Profile $by): bool
    {
        return self::locked($gated, function ($model, $current) use ($by) {
            $comment = $current->status;
            $actor = $current->profile;
            $root = $model->status;

            if (! $current->isPending() || ! $comment || ! $root || ! $actor || $actor->status !== null
                || (int) $comment->profile_id !== $current->profile_id || ! self::isRootScope($root->scope)
                || (int) $root->profile_id !== $model->profile_id || $root->profile?->status !== null
                || $model->profile_id !== (int) $by->id || ! self::isComment($comment) || ! $current->hasSignedRevision()) {
                return false;
            }

            if ($model->isLocal() && (($model->profile_id !== $current->profile_id && ($model->isLocked() || $root->comments_disabled))
                || self::blocked(self::present($model), $actor) || ! self::rootVisibleTo($root, $current->profile_id)
                || ! GatedConversationHandler::matches($current->payload, $root)
                || ! GatedProofService::verify($current->payload, $actor))) {
                return false;
            }

            self::admit($model, $current, $comment, $by);

            return true;
        });
    }

    public static function edit(Status $comment, array $attributes): ?array
    {
        $gated = GatedComment::query()->where('status_id', $comment->id)->firstOrFail();
        abort_unless($comment->local && $gated->profile_id === (int) $comment->profile_id, 403);
        abort_unless(self::revise($gated, $attributes), 409, 'This comment can no longer be edited.');

        return self::viewableComment($comment->id, (int) $comment->profile_id);
    }

    public static function revise(GatedComment $gated, array $data, ?string $request = null): bool
    {
        return self::locked($gated, function ($model, $current) use ($data, $request) {
            $comment = $current->status;
            $actor = $current->profile;
            $root = $model->status;
            $previous = $current->payload;
            $signed = $current->hasSignedRevision();

            if (! $comment || ! $actor || ! $root || (! $signed && ($request === null || ! $previous))
                || (! $current->isAdmitted() && ! $current->isPending())
                || (bool) $comment->local !== ($request === null)) {
                return false;
            }

            $summary = self::present($model);
            $decision = self::decide($summary, $actor, $root)['decision'];
            if ($request !== null && (! $model->isLocal() || $request === $current->request_url
                || $data['commentRevision'] <= $current->comment_revision || ! ReplyRequestValidator::sameSubmission($signed ? $previous : [...$previous, ...Arr::only($data, ['to', 'cc'])], $data))) {
                return false;
            }

            if (! $signed && $current->isAdmitted() && self::sameContent($previous, $data)
                && ! self::blocked($summary, $actor) && self::rootVisibleTo($root, $current->profile_id)) {
                self::keepAdmitted($model, $current, [
                    'comment_revision' => $data['commentRevision'],
                    'payload' => $data,
                    'request_url' => $request,
                    'verified_at' => now(),
                ]);
                GatedFederationService::accept($current);

                return true;
            }

            if ($comment->local && ($decision === self::NO || (! $model->isLocal() && ! $current->request_url)
                || ($decision === self::ASK && ! self::allowsEdit($current)))) {
                return false;
            }

            if ($current->isAdmitted()) {
                if ($decision !== self::YES || ! $model->isLocal()) {
                    ReplyCleanupService::preserveGatedReplies($comment, $model);
                }
                self::retract($model, $current, $comment);
            }

            $current->update([
                'state' => GatedComment::STATE_PENDING,
                'comment_revision' => $request === null ? $current->comment_revision + 1 : $data['commentRevision'],
                'payload' => $request === null ? null : $data,
                'request_url' => $request ?? $current->request_url,
                'authorization_url' => null,
                'delivery_inboxes' => null,
                'verified_at' => $request === null ? null : now(),
                'decided_at' => null,
                'decided_by' => null,
            ]);

            if ($decision === self::NO || ($decision === self::ASK && ! self::allowsEdit($current))) {
                return self::close($model, $current, $model->profile, GatedComment::STATE_DECLINED);
            }

            if ($comment->local) {
                UpdateStatusService::call($comment, $data);
                $comment->refresh();
                $signed = GatedFederationService::commentObject($comment, $root, $current, $model);
                abort_unless(ReplyRequestValidator::sameSubmission($previous, $signed), 409);
            } elseif ($signed || ! self::sameContent($previous, $data)) {
                (new StatusRemoteUpdatePipeline($data + ['content' => '', 'attachment' => []]))->handle();
                $comment->refresh();
            }

            if (! $model->isLocal()) {
                DB::afterCommit(fn () => GatedRemoteService::sendUpdate($current, $comment));
            } elseif ($decision === self::YES) {
                self::admit($model, $current, $comment);
            } else {
                self::requestDecision($model, $current);
            }

            return true;
        });
    }

    public static function sameContent(array $before, array $after): bool
    {
        foreach (['content', 'summary', 'attachment'] as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function keepAdmitted(GatedConversation $model, GatedComment $gated, array $changes = []): void
    {
        self::advance($model, $gated);
        $gated->fill($changes);
        $gated->update([
            'state' => GatedComment::STATE_ADMITTED,
            'authorization_url' => GatedFederationService::stampUrl($gated, $model->profile),
        ]);
    }

    public static function signUnsigned(GatedComment $gated): bool
    {
        return self::locked($gated, function ($model, $current) {
            $comment = $current->status;
            $root = $model->status;

            if (! $comment?->local || ! $root || $current->hasSignedRevision() || ! $current->profile || $current->profile->status !== null) {
                return false;
            }

            $admitted = $current->isAdmitted();

            if ($admitted && ! $model->isLocal()) {
                self::uncountAdmitted(self::present($model));
                Status::whereKey($comment->in_reply_to_id)->where('reply_count', '>', 0)->decrement('reply_count');
            }

            $current->update([
                'state' => GatedComment::STATE_PENDING,
                'comment_revision' => $model->isLocal() || $current->request_url ? 2 : 1,
                'conversation_sequence' => 0,
                'payload' => null,
                'verified_at' => null,
                'authorization_url' => null,
                ...($model->isLocal() ? [] : ['request_url' => null, 'decided_at' => null, 'decided_by' => null]),
            ]);

            GatedFederationService::commentObject($comment, $root, $current, $model);

            if ($admitted && $model->isLocal()) {
                self::keepAdmitted($model, $current);
            }

            return true;
        });
    }

    public static function signAgain(GatedComment $gated): bool
    {
        return self::locked($gated, function ($model, $current) {
            $comment = $current->status;
            $root = $model->status;

            if (! $comment?->local || ! $root || ! $current->isPending() || ! $current->profile || $current->profile->status !== null) {
                return false;
            }

            GatedRemoteService::forgetRequest($current);
            $current->update(['payload' => null, 'verified_at' => null, 'authorization_url' => null]);
            GatedFederationService::commentObject($comment, $root, $current, $model);

            return true;
        });
    }

    private static function allowsEdit(GatedComment $gated): bool
    {
        return ! RateLimiter::tooManyAttempts(self::requestLimitKey($gated->profile_id), self::REQUESTS_PER_HOUR)
            && GatedComment::query()->where('conversation_id', $gated->conversation_id)
                ->where('profile_id', $gated->profile_id)->where('state', GatedComment::STATE_PENDING)
                ->whereNotNull('verified_at')->count() <= self::PENDING_PER_COMMENTER;
    }

    public static function decline(GatedComment $gated, Profile $by): bool
    {
        return self::locked($gated, fn ($model, $current) => $current->isPending()
            && $model->profile_id === (int) $by->id && self::close($model, $current, $by, GatedComment::STATE_DECLINED));
    }

    public static function remove(GatedComment $gated, Profile $by): bool
    {
        return self::locked($gated, fn ($model, $current) => $model->profile_id === (int) $by->id
            && self::close($model, $current, $by, $current->isPending() ? GatedComment::STATE_DECLINED : GatedComment::STATE_REMOVED));
    }

    private static function retract(GatedConversation $model, GatedComment $gated, ?Status $comment): void
    {
        self::advance($model, $gated);
        self::uncountAdmitted(self::present($model));
        if ($comment?->in_reply_to_id) {
            Status::whereKey($comment->in_reply_to_id)->where('reply_count', '>', 0)->decrement('reply_count');
            StatusService::del($comment->in_reply_to_id);
        }

        if ($gated->status_id) {
            self::dropNotifications($gated->status_id);
        }

        if ($model->isLocal() && ! $comment?->local_only) {
            GatedFederationService::relayRemove($gated, $comment);
        }
    }

    private static function close(GatedConversation $model, GatedComment $gated, Profile $by, int $state): bool
    {
        if (! $gated->isPending() && ! $gated->isAdmitted()) {
            return false;
        }

        $comment = $gated->status;
        if ($comment) {
            ReplyCleanupService::preserveGatedReplies($comment, $model);
        }
        if ($gated->isAdmitted()) {
            self::retract($model, $gated, $comment);
        }

        $gated->update([
            'state' => $state,
            'decided_at' => now(),
            'decided_by' => $by->id,
            'authorization_url' => null,
            'verified_at' => null,
            'delivery_inboxes' => null,
            'payload' => null,
        ]);

        $conversation = self::present($model);
        self::clearRequest($conversation, $gated->profile_id);
        $commenter = $gated->profile;
        if ($state === GatedComment::STATE_DECLINED && $model->isLocal() && $commenter?->domain
            && $gated->request_url && ! self::blocked($conversation, $commenter)) {
            GatedFederationService::reject($gated->request_url, $by, $commenter);
        }

        if ($comment && ! $comment->local) {
            self::dropRemoteCopy($gated, $comment);
        }

        return true;
    }

    public static function cancel(GatedComment $gated, Profile $by): bool
    {
        return self::locked($gated, fn ($model, $current) => $current->profile_id === (int) $by->id
            && self::close($model, $current, $by, GatedComment::STATE_WITHDRAWN));
    }

    public static function withdrawn(Status $status): bool
    {
        $gated = GatedComment::query()->where('status_id', $status->id)->first();
        if ($gated) {
            self::locked($gated, function ($model, $current) use ($status) {
                ReplyCleanupService::preserveGatedReplies($status, $model);
                if ($current->isAdmitted()) {
                    self::retract($model, $current, $status);
                }

                if ($current->isPending() || $current->isAdmitted()) {
                    $current->update(['state' => GatedComment::STATE_WITHDRAWN, 'payload' => null,
                        'delivery_inboxes' => null, 'authorization_url' => null, 'verified_at' => null]);
                    self::clearRequest(self::present($model), $current->profile_id);
                }

                if (self::authorGone($current->profile_id)) {
                    $current->delete();
                }

                return true;
            });
        }

        return false;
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
        DB::table('gated_comment_events')->where('conversation_id', $conversation->id)->delete();
        DB::table('gated_submissions')->where('conversation_id', $conversation->id)->delete();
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
            ->whereNotNull('verified_at')->count();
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

        if ($viewerId !== null && ! $owner) {
            $viewer = Profile::query()->find($viewerId);
            $conversation = self::get($info['root_id']);
            if (! $viewer || ! $conversation || self::blocked($conversation, $viewer)) {
                return null;
            }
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

        RemoteStatusDelete::dispatch($comment)->onQueue('delete')->afterCommit();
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
            ->whereNotNull('verified_at')->exists();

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
