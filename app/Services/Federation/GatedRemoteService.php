<?php

namespace App\Services\Federation;

use App\Federation\Handlers\GatedConversationHandler;
use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\Federation\SyncGatedContainer;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusRemoteUpdatePipeline;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\Circle;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\FollowerService;
use App\Services\GatedConversationService;
use App\Services\PostLanguageService;
use App\Services\QuotePostService;
use App\Services\SanitizeService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GatedRemoteService
{
    public const SYNC_LOCK = 'pf:gated:sync:touch:';

    public const SYNC_EVERY = 600;

    public const SYNC_PAGES = 20;

    public const SYNC_ITEMS = 400;

    public const MAX_AGE = 3600;

    public const RESEND_AFTER = 3660;

    public static function storeRoot(array $payload, Profile $signer): void
    {
        $object = $payload['object'] ?? null;

        if (! GatedFederationService::enabled() || ! is_array($object) || array_is_list($object) || isset($object['inReplyTo'])) {
            return;
        }

        if (($object['type'] ?? null) !== GatedConversationService::OBJECT_TYPE) {
            return;
        }

        $actor = $signer->remote_url;

        if ($signer->domain === null || ! $actor || ($payload['actor'] ?? null) !== $actor || ($object['attributedTo'] ?? null) !== $actor) {
            return;
        }

        $id = ReplyRequestValidator::url($object['id'] ?? null);
        $context = ReplyRequestValidator::url($object['context'] ?? null);

        if (
            ! $id || ! $context || $id === $context
            || ! ReplyRequestValidator::sameOrigin($id, $actor)
            || ! ReplyRequestValidator::sameOrigin($context, $actor)
            || (isset($payload['type']) && ! self::validActivity($payload, $signer))
            || array_intersect(['bto', 'bcc', 'audience', 'inReplyTo'], array_keys($object))
        ) {
            return;
        }

        $to = ReplyRequestValidator::addresses($object['to'] ?? []);
        $cc = ReplyRequestValidator::addresses($object['cc'] ?? []);
        $published = $object['published'] ?? null;

        if ($to === null || $cc === null || (! $to && ! $cc) || ! self::time($published)) {
            return;
        }

        if (! self::validPolicy($object['interactionPolicy'] ?? null)) {
            return;
        }

        $public = in_array(GatedFederationService::PUBLIC, [...$to, ...$cc], true);
        $circle = self::circleFor([...$to, ...$cc], $object['interactionPolicy'], $signer);

        if ((! $public && ! $circle) || (! $circle && ! isset($object['interactionPolicy']['canQuote'], $object['interactionPolicy']['canAnnounce']))) {
            return;
        }

        $automatic = ReplyRequestValidator::addresses($object['interactionPolicy']['canReply']['automaticApproval'] ?? []) ?? [];
        $commentCircle = $circle ?? self::circleFor($automatic, $object['interactionPolicy'], $signer);

        foreach (['content', 'summary'] as $field) {
            if (isset($object[$field]) && ! is_string($object[$field])) {
                return;
            }
        }

        $url = is_string($object['url'] ?? null) && ReplyRequestValidator::sameOrigin($object['url'], $id) ? $object['url'] : $id;

        $taken = Status::withTrashed()->where(fn ($query) => $query->where('object_url', $id)->orWhere('uri', $url))->exists()
            || GatedConversation::query()->where('container_url', $context)->exists();

        if ($taken) {
            return;
        }

        $scope = $circle
            ? ($public ? CircleService::PUBLIC_SCOPE : CircleService::SCOPE)
            : Helpers::getScope($object, $url);

        if ($signer->unlisted && $scope === 'public') {
            $scope = 'unlisted';
        }

        if (! GatedConversationService::isRootScope($scope)) {
            return;
        }

        $sensitive = Helpers::getSensitive($object, $url) || (bool) $signer->cw;
        [$policy, $locked] = self::policy($object['interactionPolicy'], $signer);

        if ($commentCircle) {
            $policy = GatedConversation::POLICY_CIRCLE;
        }

        $status = DB::transaction(function () use ($url, $signer, $id, $object, $published, $sensitive, $scope, $context, $policy, $locked, $circle, $commentCircle) {
            $status = $circle
                ? self::insertCircleRoot($url, $signer, $id, $object, $published, $sensitive, $scope)
                : Helpers::createOrUpdateStatus($url, $signer, $id, $object, $published, null, $sensitive, $scope, false);

            if (! $status) {
                return null;
            }

            GatedConversation::create([
                'status_id' => $status->id,
                'profile_id' => $signer->id,
                'circle_id' => $commentCircle?->id,
                'container_url' => $context,
                'audience' => [
                    'to' => $object['to'] ?? [],
                    'cc' => $object['cc'] ?? [],
                    'published' => $published,
                    'interactionPolicy' => $object['interactionPolicy'],
                ],
                'reply_policy' => $policy,
                'locked_at' => $locked ? now() : null,
            ]);

            return $status;
        });

        if (! $status) {
            return;
        }

        SyncGatedContainer::dispatch((int) GatedConversation::where('status_id', $status->id)->value('id'))->onQueue('low');
        Helpers::importNoteAttachment($object, $status);

        if (! empty($object['tag']) && is_array($object['tag'])) {
            StatusTagsPipeline::dispatch($object, $status);
        }

        if ($circle) {
            CircleService::posted($circle->id);

            return;
        }

        Helpers::handleStatusPostProcessing($status, $signer->id, $url);
    }

    public static function resolve(array $object, string $fetchedFrom): ?Status
    {
        if (GatedFederationService::enabled() && ($object['type'] ?? null) === GatedConversationService::OBJECT_TYPE && isset($object['inReplyTo'])) {
            return self::resolveComment($object, $fetchedFrom);
        }

        if (! GatedFederationService::enabled() || ! self::isRootObject($object)) {
            return null;
        }

        $id = ReplyRequestValidator::url($object['id'] ?? null);
        $actor = ReplyRequestValidator::url($object['attributedTo'] ?? null);

        if (! $id || ! $actor || ! ReplyRequestValidator::sameOrigin($id, $actor)) {
            return null;
        }

        $known = Status::query()->whereNull('reblog_of_id')->where(fn ($query) => $query->where('object_url', $id)->orWhere('uri', $id))->first();

        if ($known) {
            return $known->object_url === $id && GatedConversationService::isProtected($known->id) ? $known : null;
        }

        if ($fetchedFrom !== $id) {
            $object = self::fetch($id);

            if (! is_array($object) || ($object['id'] ?? null) !== $id || ($object['attributedTo'] ?? null) !== $actor || ! self::isRootObject($object)) {
                return null;
            }
        }

        $author = Helpers::profileFetch($actor);

        if (! $author || $author->domain === null || $author->remote_url !== $actor) {
            return null;
        }

        self::storeRoot(['actor' => $actor, 'object' => $object], $author);

        $stored = Status::query()->whereNull('reblog_of_id')->where('object_url', $id)->first();

        return $stored && GatedConversationService::isProtected($stored->id) ? $stored : null;
    }

    private static function isRootObject(array $object): bool
    {
        return ! array_is_list($object)
            && ($object['type'] ?? null) === GatedConversationService::OBJECT_TYPE
            && ! array_key_exists('inReplyTo', $object);
    }

    private static function circleFor(array $addresses, array $interactionPolicy, Profile $owner): ?Circle
    {
        // A locked Circle post names only the author in canReply, while
        // canLike still names the Circle. Accept either approval list as
        // evidence that an audience address is the author's Circle, or a
        // post published with comments locked is dropped entirely and a
        // later unlock Update is ignored because the post is unknown.
        // The lock itself is preserved separately via locked_at.
        $reply = ReplyRequestValidator::addresses($interactionPolicy['canReply']['automaticApproval'] ?? []) ?? [];
        $like = ReplyRequestValidator::addresses($interactionPolicy['canLike']['automaticApproval'] ?? []) ?? [];
        $automatic = array_values(array_unique([...$reply, ...$like]));

        $skip = array_filter([GatedFederationService::PUBLIC, $owner->remote_url, $owner->followers_url, $owner->remote_url.'/followers']);

        foreach (array_values(array_intersect($addresses, $automatic)) as $address) {
            if (in_array($address, $skip, true) || ! ReplyRequestValidator::sameOrigin($address, $owner->remote_url)) {
                continue;
            }

            $discover = str_contains((string) parse_url($address, PHP_URL_PATH), '/circles/');
            $circle = CircleFederationService::remoteCircle($address, $owner, $discover);

            if ($circle) {
                return $circle;
            }
        }

        return null;
    }

    private static function insertCircleRoot(string $url, Profile $owner, string $id, array $object, string $published, bool $sensitive, string $scope): ?Status
    {
        $sanitize = app(SanitizeService::class);
        $html = $sanitize->html((string) ($object['content'] ?? ''));
        $summary = $sensitive && isset($object['summary']) ? strip_tags($sanitize->html($object['summary'])) : null;

        $status = new Status;
        $status->forceFill([
            'profile_id' => $owner->id,
            'uri' => $url,
            'url' => $url,
            'object_url' => $id,
            'caption' => strip_tags($html),
            'rendered' => $html,
            'created_at' => Carbon::parse($published)->utc(),
            'local' => false,
            'is_nsfw' => $sensitive,
            'cw_summary' => $summary,
            'scope' => $scope,
            'visibility' => CircleService::VISIBILITY,
            'type' => 'text',
            'comments_disabled' => false,
            'quote_policy' => QuotePostService::remotePolicyFlags($object, $owner),
            'language' => PostLanguageService::fromObject($object),
        ]);

        try {
            $status->save();
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return $status;
    }

    public static function updateRoot(array $payload, ?Profile $signer): bool
    {
        $object = $payload['object'] ?? null;
        $id = is_array($object) ? ReplyRequestValidator::url($object['id'] ?? null) : null;
        $root = $id ? Status::query()->where('object_url', $id)->whereNull('in_reply_to_id')->first() : null;
        $conversation = $root ? GatedConversation::query()->where('status_id', $root->id)->first() : null;

        if (! $root || ! $conversation || $conversation->isLocal()) {
            return false;
        }

        if (
            ! $signer || ! self::validActivity($payload, $signer) || ! self::matchesRoot($object, $root, $conversation, $signer)
        ) {
            return true;
        }

        (new StatusRemoteUpdatePipeline($object))->handle();
        self::updateAudience($conversation, $object, $signer);

        return true;
    }

    private static function updateAudience(GatedConversation $conversation, array $object, Profile $owner, bool $current = false): void
    {
        [$policy, $locked] = self::policy($object['interactionPolicy'], $owner);
        $audience = (array) $conversation->audience;
        $changed = ! ReplyRequestValidator::matchesAudience($object, $audience);

        if ($changed) {
            $audience = [...$audience, 'to' => $object['to'] ?? [], 'cc' => $object['cc'] ?? []];
        }

        if ($current) {
            $audience['published'] = $object['published'];
        }

        $conversation->reply_policy = $conversation->circle_id ? GatedConversation::POLICY_CIRCLE : $policy;
        $conversation->locked_at = $locked ? ($conversation->locked_at ?? now()) : null;
        $conversation->audience = [...$audience, 'interactionPolicy' => $object['interactionPolicy']];
        $conversation->save();
        StatusService::del($conversation->status_id);

        if (! $changed) {
            return;
        }

        $conversation->comments()->where('state', GatedComment::STATE_PENDING)->whereNotNull('verified_at')
            ->whereRelation('status', 'local', true)->get()
            ->each(function (GatedComment $gated) {
                if (GatedConversationService::signAgain($gated)) {
                    self::submit($gated, $gated->status, $gated->comment_revision > 1);
                }
            });
    }

    private static function keepsAudience(array $object, GatedConversation $conversation, Profile $owner): bool
    {
        $audience = (array) $conversation->audience;

        if (ReplyRequestValidator::matchesAudience($object, $audience)) {
            return true;
        }

        if (isset($audience['published']) || array_intersect(['bto', 'bcc', 'audience'], array_keys($object))) {
            return false;
        }

        $required = array_filter([GatedFederationService::PUBLIC, $owner->followers_url, $owner->remote_url.'/followers', $conversation->circle?->remote_url]);

        foreach (['to', 'cc'] as $field) {
            $before = ReplyRequestValidator::addresses($audience[$field] ?? []);
            $after = ReplyRequestValidator::addresses($object[$field] ?? []);

            if ($before === null || $after === null || array_diff($after, $before) || array_intersect(array_diff($before, $after), $required)) {
                return false;
            }
        }

        return true;
    }

    private static function validActivity(array $activity, Profile $actor): bool
    {
        return $actor->remote_url && ReplyRequestValidator::activity($activity, $actor->remote_url);
    }

    private static function matchesRoot(array $object, Status $root, GatedConversation $conversation, Profile $owner): bool
    {
        $published = self::time($object['published'] ?? null);

        return self::isRootObject($object)
            && self::validPolicy($object['interactionPolicy'] ?? null)
            && ($conversation->circle_id || isset($object['interactionPolicy']['canAnnounce'], $object['interactionPolicy']['canQuote']))
            && $owner->id === $conversation->profile_id
            && $owner->id === $root->profile_id
            && ($object['attributedTo'] ?? null) === $owner->remote_url
            && ($object['context'] ?? null) === $conversation->container_url
            && ($object['id'] ?? null) === $root->object_url
            && $published && $root->created_at->timestamp === $published->timestamp
            && (! isset($conversation->audience['published']) || $object['published'] === $conversation->audience['published'])
            && (! isset($object['content']) || is_string($object['content']))
            && (! isset($object['summary']) || is_string($object['summary']))
            && self::keepsAudience($object, $conversation, $owner);
    }

    private static function validPolicy(mixed $policy): bool
    {
        if (! is_array($policy) || ! isset($policy['canReply'], $policy['canLike'])) {
            return false;
        }

        foreach (['canReply', 'canLike', 'canAnnounce', 'canQuote'] as $action) {
            $rule = $policy[$action] ?? [];

            if (! is_array($rule) || ($rule && array_is_list($rule))) {
                return false;
            }

            foreach (['automaticApproval', 'manualApproval'] as $property) {
                $addresses = ReplyRequestValidator::addresses($rule[$property] ?? []);

                if ($addresses === null) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function decision(array $conversation, Profile $profile): string
    {
        $model = GatedConversation::query()->find($conversation['id']);
        $owner = $model?->profile;
        $reply = $model?->audience['interactionPolicy']['canReply'] ?? null;

        if (! $owner || ! $owner->remote_url || ! is_array($reply) || $model->isLocked()) {
            return GatedConversationService::NO;
        }

        $automatic = ReplyRequestValidator::addresses($reply['automaticApproval'] ?? []) ?? [];
        $manual = ReplyRequestValidator::addresses($reply['manualApproval'] ?? []) ?? [];
        $collections = [];

        if (FollowerService::follows($profile->id, $owner->id)) {
            $collections[] = $owner->followers_url ?: $owner->remote_url.'/followers';
        }

        if (FollowerService::follows($owner->id, $profile->id)) {
            $collections[] = $owner->following_url ?: $owner->remote_url.'/following';
        }

        if ($model->circle_id && CircleService::isMember($model->circle_id, $profile->id)) {
            $collections[] = $model->circle?->remote_url;
        }

        foreach ([[$profile->permalink()], $collections, [GatedFederationService::PUBLIC]] as $tier) {
            if (array_intersect($tier, $automatic)) {
                return GatedConversationService::YES;
            }

            if (array_intersect($tier, $manual)) {
                return GatedConversationService::ASK;
            }
        }

        return GatedConversationService::NO;
    }

    public static function add(array $payload, Closure $signer): bool
    {
        $conversation = self::targetConversation($payload);

        if (! $conversation) {
            return false;
        }

        $owner = self::owner($conversation, $payload, $signer());
        $root = $owner ? $conversation->status : null;
        $object = $payload['object'] ?? null;
        $published = self::time($payload['published'] ?? null);
        $sequence = $payload['conversationSequence'] ?? null;
        $stamp = ReplyRequestValidator::url($payload['replyAuthorization'] ?? null);

        if (! $root || ! $published || ! is_array($object) || ! is_int($sequence) || $sequence > 9007199254740991
            || $sequence <= $conversation->conversation_sequence || ! $stamp
            || ! ReplyRequestValidator::sameOrigin($stamp, $owner->remote_url)) {
            return true;
        }

        if ($published->isFuture() || $published->lte(now()->subHour())) {
            self::touch($root->id);

            return true;
        }

        if (! $conversation->synced_at || ! isset($conversation->audience['published'])) {
            $collection = self::readCollection($conversation, $root, $owner);

            if (! $collection) {
                self::touch($root->id);

                return true;
            }
        }

        $author = self::verifyComment($object, $conversation, $root);

        if (! $author) {
            if (! isset($conversation->audience['published'])) {
                self::touch($root->id);
            }

            return true;
        }

        DB::transaction(function () use ($conversation, $root, $owner, $object, $author, $sequence, $published, $stamp) {
            $locked = GatedConversation::query()->lockForUpdate()->find($conversation->id);

            if (! $locked || $sequence <= $locked->conversation_sequence || self::removal($locked, $object['id']) >= $sequence) {
                return;
            }

            if (! self::admit($locked, $root, $owner, $object, $author, $sequence, $published, $stamp)) {
                self::touch($root->id);
            }
        });

        return true;
    }

    public static function remove(array $payload, Closure $signer): bool
    {
        $conversation = self::targetConversation($payload);

        if (! $conversation) {
            return false;
        }

        $owner = self::owner($conversation, $payload, $signer());
        $id = ReplyRequestValidator::url($payload['object'] ?? null);
        $sequence = $payload['conversationSequence'] ?? null;

        if (! $owner || ! $id || ! is_int($sequence) || $sequence > 9007199254740991 || ! self::time($payload['published'] ?? null)) {
            return true;
        }

        DB::transaction(function () use ($conversation, $owner, $id, $sequence) {
            $locked = GatedConversation::query()->lockForUpdate()->find($conversation->id);

            if (! $locked || $sequence <= $locked->conversation_sequence || self::removal($locked, $id) >= $sequence) {
                return;
            }

            $gated = $locked->comments()->where('object_url', $id)->lockForUpdate()->first();

            if ($gated && ($gated->object_url !== $id || ($gated->isAdmitted() && $gated->conversation_sequence > $sequence))) {
                return;
            }

            DB::table('gated_comment_events')->updateOrInsert(
                ['conversation_id' => $locked->id, 'object_url' => $id],
                ['sequence' => $sequence]
            );

            if ($gated?->isAdmitted()) {
                self::withdraw($gated, $owner, $sequence);
            }
        });

        return true;
    }

    private static function removal(GatedConversation $conversation, string $id): int
    {
        return (int) DB::table('gated_comment_events')->where('conversation_id', $conversation->id)
            ->where('object_url', $id)->value('sequence');
    }

    private static function withdraw(GatedComment $gated, Profile $owner, int $sequence): void
    {
        $comment = $gated->status;

        if ($comment && ! $comment->local && $comment->object_url === $gated->object_url) {
            $comment->forceFill(['object_url' => null, 'url' => null, 'uri' => null])->saveQuietly();
        }

        $published = self::time($gated->payload['published'] ?? null);
        GatedConversationService::remove($gated, $owner);
        $gated->update(['conversation_sequence' => $sequence, 'event_at' => $published]);
    }

    public static function answer(array $payload, Closure $signer, bool $accepted): bool
    {
        $url = $payload['object'] ?? null;
        $id = self::requestId($url);

        if ($id === null) {
            return false;
        }

        $gated = GatedComment::query()->find($id);
        $conversation = $gated && $gated->request_url === $url ? $gated->conversation : null;
        $owner = $conversation && ! $conversation->isLocal() ? self::owner($conversation, $payload, $signer()) : null;
        $commenter = $owner ? $gated->profile : null;

        if (! $commenter || $commenter->domain !== null || ! $gated->isPending()
            || $url !== self::requestUrl($gated, $commenter)
            || ! ReplyRequestValidator::activity($payload, $owner->remote_url, $commenter->permalink())) {
            return true;
        }

        $stamp = ReplyRequestValidator::url($payload['result'] ?? null);
        $sequence = null;

        if ($accepted) {
            $root = $conversation->status;
            $comment = $gated->payload;

            if (! $root || ! $stamp || ! ReplyRequestValidator::sameOrigin($stamp, $owner->remote_url)
                || ! $comment || ! GatedProofService::verify($comment, $commenter)) {
                return true;
            }

            $receipt = self::fetch($stamp, $commenter);

            if (! $receipt || ! GatedSnapshot::matchesReceipt($receipt, $stamp, $owner->remote_url, $root->object_url, $comment)) {
                return true;
            }

            $sequence = $receipt['conversationSequence'];
        }

        DB::transaction(function () use ($conversation, $owner, $id, $url, $accepted, $sequence, $stamp, $gated) {
            $locked = GatedConversation::query()->lockForUpdate()->find($conversation->id);
            $pending = $locked?->comments()->whereKey($id)->lockForUpdate()->first();

            if (! $pending?->isPending() || $pending->request_url !== $url || $pending->comment_revision !== $gated->comment_revision || $pending->authorization_url) {
                return;
            }

            if (! $accepted) {
                GatedConversationService::decline($pending, $owner);
            } elseif ($sequence > max($locked->conversation_sequence, self::removal($locked, $pending->object_url))) {
                $pending->update(['authorization_url' => $stamp, 'conversation_sequence' => $sequence]);
                self::touch($locked->status_id);
            }
        });

        return true;
    }

    public static function requestUrl(GatedComment $gated, Profile $commenter): string
    {
        $revision = (int) $gated->comment_revision;

        return $commenter->permalink('#gated/requests/'.$gated->id.($revision > 1 ? '/'.$revision : ''));
    }

    public static function sendRequest(GatedComment $gated, Status $comment): void
    {
        self::submit($gated, $comment, false);
    }

    public static function sendUpdate(GatedComment $gated, Status $comment): void
    {
        self::submit($gated, $comment, true);
    }

    private static function submit(GatedComment $gated, Status $comment, bool $edit): void
    {
        $context = self::remoteContext($gated);
        $commenter = $comment->profile;

        if (! $context || ! $commenter || $commenter->domain !== null || ! $gated->isPending()
            || $comment->id !== $gated->status_id || $edit !== ($gated->comment_revision > 1)) {
            return;
        }

        [$conversation, $root, $owner] = $context;
        $url = self::requestUrl($gated, $commenter);
        $object = GatedFederationService::commentObject($comment, $root, $gated, $conversation);

        if ($url === $gated->request_url || ($object['commentRevision'] ?? null) !== $gated->comment_revision
            || ! ReplyRequestValidator::comment($object, $commenter->permalink())
            || ! ReplyRequestValidator::matchesAudience($object, (array) $conversation->audience)) {
            return;
        }

        $claimed = GatedComment::query()->whereKey($gated->id)->where('state', GatedComment::STATE_PENDING)
            ->where('request_url', $gated->request_url)->where('comment_revision', $gated->comment_revision)
            ->update(['request_url' => $url, 'authorization_url' => null]);

        if (! $claimed) {
            return;
        }

        $gated->request_url = $url;
        $activity = [
            '@context' => GatedFederationService::CONTEXT,
            'id' => $url,
            'type' => $edit ? 'Update' : 'ReplyRequest',
            'actor' => $commenter->permalink(),
            'to' => $owner->remote_url,
            'object' => $edit ? $object : $root->object_url,
        ];

        if (! $edit) {
            $activity['instrument'] = $object;
        }

        $now = now()->getTimestamp();
        $wait = max(0, (int) Cache::get(self::sentKey($url)) + self::RESEND_AFTER - $now);
        Cache::put(self::sentKey($url), $now + $wait, $wait + self::RESEND_AFTER);

        DeliverGatedActivity::dispatch((int) $commenter->id, (int) $owner->id, $activity)->onQueue('high')->delay($wait ?: null);
    }

    public static function forgetRequest(GatedComment $gated): void
    {
        if ($gated->request_url && $gated->verified_at) {
            Cache::add(self::sentKey($gated->request_url), $gated->verified_at->getTimestamp(), self::RESEND_AFTER);
        }

        $gated->update(['request_url' => null]);
    }

    private static function sentKey(string $url): string
    {
        return 'pf:gated:request:'.hash('sha256', $url);
    }

    public static function resendUnsent(): int
    {
        $resent = 0;
        $remote = GatedConversation::query()->whereNotNull('container_url')->select('id');

        GatedComment::query()->whereNull('request_url')->where('state', GatedComment::STATE_PENDING)
            ->whereIn('conversation_id', $remote)->chunkById(200, function ($rows) use (&$resent) {
                foreach ($rows as $gated) {
                    $comment = $gated->status;

                    if ($comment?->local && $comment->scope === GatedConversationService::SCOPE) {
                        self::submit($gated, $comment, $gated->comment_revision > 1);
                        $resent += (int) (bool) $gated->request_url;
                    }
                }
            });

        return $resent;
    }

    public static function deletion(Status $comment, Profile $author): ?array
    {
        $gated = GatedComment::query()->where('status_id', $comment->id)->first();
        $context = $gated ? self::remoteContext($gated) : null;

        if (! $context || $author->domain !== null || $gated->profile_id !== $author->id || ! $gated->request_url || ! ($gated->isPending() || $gated->isAdmitted())) {
            return null;
        }

        $inbox = GatedFederationService::inbox($context[2]);

        return $inbox === null ? null : [
            'activity' => [
                '@context' => GatedFederationService::AS_CONTEXT,
                'id' => $comment->permalink('#delete'),
                'type' => 'Delete',
                'actor' => $author->permalink(),
                'to' => [$context[2]->remote_url],
                'object' => $gated->object_url,
                'target' => $context[0]->container_url,
            ],
            'inboxes' => [$inbox],
        ];
    }

    public static function touch(int|string|null $statusId): void
    {
        $conversation = GatedConversationService::get($statusId);

        if (! $conversation) {
            $info = GatedConversationService::comment($statusId);
            $conversation = $info ? GatedConversationService::get($info['root_id']) : null;
        }

        if (! $conversation || $conversation['container_url'] === null || ! GatedFederationService::enabled()) {
            return;
        }

        if (Cache::add(self::SYNC_LOCK.$conversation['id'], 1, self::SYNC_EVERY)) {
            SyncGatedContainer::dispatch((int) $conversation['id'])->onQueue('low');
        }
    }

    public static function policy(array $interactionPolicy, Profile $owner): array
    {
        $reply = is_array($interactionPolicy['canReply'] ?? null) ? $interactionPolicy['canReply'] : [];
        $automatic = ReplyRequestValidator::addresses($reply['automaticApproval'] ?? []) ?? [];
        $manual = ReplyRequestValidator::addresses($reply['manualApproval'] ?? []) ?? [];
        $self = array_filter([$owner->remote_url]);
        $followers = array_filter([$owner->followers_url, $owner->remote_url.'/followers']);
        $following = $owner->remote_url.'/following';

        if (array_diff($automatic, $self) === [] && $manual === []) {
            return [GatedConversation::POLICY_ANYONE, true];
        }

        $policy = match (true) {
            in_array(GatedFederationService::PUBLIC, $automatic, true) => GatedConversation::POLICY_OPEN,
            array_intersect($followers, $automatic) !== [] => GatedConversation::POLICY_FOLLOWERS,
            in_array($following, $automatic, true) => GatedConversation::POLICY_FOLLOWING,
            in_array(GatedFederationService::PUBLIC, $manual, true) => GatedConversation::POLICY_ANYONE,
            default => GatedConversation::POLICY_MENTIONED,
        };

        return [$policy, false];
    }

    private static function verifyComment(array $object, GatedConversation $conversation, Status $root): ?Profile
    {
        $actor = ReplyRequestValidator::url($object['attributedTo'] ?? null);

        if (! $actor || ! ReplyRequestValidator::comment($object, $actor)
            || $object['context'] !== $conversation->container_url || $object['id'] === $root->object_url
            || ! ReplyRequestValidator::matchesAudience($object, (array) $conversation->audience)) {
            return null;
        }

        if ($object['inReplyTo'] !== $root->object_url) {
            $other = GatedComment::query()->where('object_url', $object['inReplyTo'])
                ->where('conversation_id', '!=', $conversation->id)->exists();

            if ($other || Status::query()->where('object_url', $object['inReplyTo'])->where('scope', '!=', GatedConversationService::SCOPE)->exists()) {
                return null;
            }
        }

        if (Helpers::isLocalDomain(ReplyRequestValidator::host($actor))) {
            $author = $conversation->comments()->where('object_url', $object['id'])->first()?->profile;
        } else {
            $author = Profile::query()->where('remote_url', $actor)->first() ?? Helpers::profileFetch($actor);
        }

        if (! $author || $author->status !== null || $author->permalink() !== $actor
            || ($author->domain && ! FederationPolicy::allows($author->domain))
            || GatedConversationService::blocked(GatedConversationService::present($conversation), $author)
            || ! GatedProofService::verify($object, $author)) {
            return null;
        }

        return $author;
    }

    private static function admit(
        GatedConversation $conversation,
        Status $root,
        Profile $owner,
        array $object,
        Profile $author,
        int $sequence,
        CarbonInterface $verified,
        ?string $stamp = null
    ): bool {
        $id = $object['id'];
        $snapshot = $stamp === null;
        $revision = $object['commentRevision'];
        $existing = $conversation->comments()->where('object_url', $id)->lockForUpdate()->first();

        if ($existing && ($existing->object_url !== $id || $existing->profile_id !== $author->id)) {
            return false;
        }

        if ($existing && $existing->conversation_sequence > $sequence) {
            return true;
        }

        if ($existing && in_array($existing->state, [GatedComment::STATE_DECLINED, GatedComment::STATE_WITHDRAWN], true)) {
            return true;
        }

        $same = $existing && $existing->comment_revision === $revision
            && ($existing->payload['proof']['proofValue'] ?? null) === $object['proof']['proofValue'];

        if ($existing && $existing->payload && ! ReplyRequestValidator::sameSubmission($existing->payload, $object)) {
            return false;
        }

        if ($existing?->isPending() && $revision < $existing->comment_revision) {
            return true;
        }

        if ($existing?->isAdmitted() && ! $snapshot && $existing->conversation_sequence === $sequence && $same) {
            return true;
        }

        if ($existing && ($revision < $existing->comment_revision
            || (! $same && $existing->hasSignedRevision() && $existing->comment_revision === $revision)
            || (! $snapshot && $existing->isAdmitted() && $existing->conversation_sequence === $sequence))) {
            if (! $snapshot && $existing->isAdmitted()) {
                $existing->update(['verified_at' => null]);
                StatusService::del($existing->status_id);
            }

            return false;
        }

        $changes = [
            'conversation_sequence' => $sequence,
            'comment_revision' => $revision,
            'payload' => $object,
            'authorization_url' => $stamp ?? ($same ? $existing->authorization_url : null),
            'event_at' => $verified,
            'verified_at' => $verified,
        ];

        if ($author->domain === null) {
            if (! $same || ! $existing->status?->local || (! $existing->isPending() && ! $existing->isAdmitted())) {
                return false;
            }

            if ($existing->isPending() && $existing->authorization_url && ! $snapshot
                && ($existing->authorization_url !== $stamp || $existing->conversation_sequence !== $sequence)) {
                return false;
            }

            $existing->update($changes);

            return $existing->isAdmitted() || GatedConversationService::approve($existing, $owner);
        }

        if ($existing?->isAdmitted()) {
            if (! $same && ! self::onlySigned($existing, $object)) {
                $status = $existing->status;

                if (! $status || $status->local || $status->object_url !== $id || $status->profile_id !== $author->id) {
                    return false;
                }

                (new StatusRemoteUpdatePipeline($object + ['content' => '', 'attachment' => []]))->handle();
                StatusTagsPipeline::dispatch($object, $status->fresh())->afterCommit();
            }

            $existing->update($changes);

            return true;
        }

        if ($existing && ($existing->state !== GatedComment::STATE_REMOVED
            || $existing->comment_revision >= $revision
            || ($existing->event_at && $existing->event_at->timestamp !== self::time($object['published'])?->timestamp)
            || ($existing->parent_url ?? $root->object_url) !== $object['inReplyTo'])) {
            return false;
        }

        $parentUrl = $object['inReplyTo'] === $root->object_url ? null : $object['inReplyTo'];
        $parent = $parentUrl ? $conversation->comments()->where('object_url', $parentUrl)
            ->where('state', GatedComment::STATE_ADMITTED)->first()?->status : null;
        $parent ??= $root;
        $status = GatedConversationHandler::store($author, $object, $parent);

        if (! $status) {
            return false;
        }

        $existing?->delete();
        GatedConversationService::record(GatedConversationService::present($conversation), $parent, $status, GatedConversationService::YES, [
            ...$changes,
            'object_url' => $id,
            'parent_url' => $parentUrl,
        ]);

        return true;
    }

    private static function onlySigned(GatedComment $existing, array $object): bool
    {
        $status = $existing->status;

        if (! $status || $existing->hasSignedRevision()) {
            return false;
        }

        if ($existing->payload) {
            return GatedConversationService::sameContent($existing->payload, $object);
        }

        $content = app(SanitizeService::class)->html((string) ($object['content'] ?? ''));

        return strip_tags($content) === $status->caption
            && count((array) ($object['attachment'] ?? [])) === $status->media()->count();
    }

    private static function resolveComment(array $object, string $fetchedFrom): ?Status
    {
        $context = ReplyRequestValidator::url($object['context'] ?? null);
        $id = ReplyRequestValidator::url($object['id'] ?? null);

        if (! $context || ! $id || ! ReplyRequestValidator::sameOrigin($fetchedFrom, $id)) {
            return null;
        }

        $collection = self::fetch($context);
        $post = ReplyRequestValidator::url($collection['gatedPost'] ?? null);
        $owner = ReplyRequestValidator::url($collection['attributedTo'] ?? null);

        if (! $post || ! $owner || ! GatedSnapshot::belongsTo($collection, $context, $post, $owner)) {
            return null;
        }

        $root = self::fetch($post);

        if (! $root || ! self::isRootObject($root) || ($root['id'] ?? null) !== $post
            || ($root['context'] ?? null) !== $context || ($root['attributedTo'] ?? null) !== $owner) {
            return null;
        }

        $status = self::resolve($root, $post);
        $conversation = $status ? GatedConversation::query()->where('status_id', $status->id)->where('container_url', $context)->first() : null;

        if (! $conversation || ! in_array($status->scope, GatedConversationService::ROOT_SCOPES, true)) {
            return null;
        }

        self::sync($conversation);
        $admitted = $conversation->comments()->where('object_url', $id)->where('state', GatedComment::STATE_ADMITTED)
            ->where('verified_at', '>', now()->subHour())->first();

        return $admitted && $admitted->object_url === $id && $admitted->hasSignedRevision() ? $admitted->status : null;
    }

    private static function reader(GatedConversation $conversation, Status $root): Profile|false|null
    {
        if (in_array($root->scope, [...GatedConversationService::ROOT_SCOPES, CircleService::PUBLIC_SCOPE], true)) {
            return null;
        }

        if (! $conversation->circle_id || $root->scope !== CircleService::SCOPE) {
            return false;
        }

        return Profile::query()->whereIn('id', CircleService::memberIds($conversation->circle_id))
            ->whereNull('domain')->whereNull('status')->whereNotNull('private_key')->first() ?? false;
    }

    private static function readCollection(GatedConversation $conversation, Status $root, Profile $owner, ?int &$ttl = null): ?array
    {
        $reader = self::reader($conversation, $root);

        if ($reader === false || ! ReplyRequestValidator::sameOrigin($conversation->container_url, $owner->remote_url)) {
            return null;
        }

        $collection = self::fetch($conversation->container_url, $reader, $ttl);

        return $collection && GatedSnapshot::belongsTo($collection, $conversation->container_url, $root->object_url, $owner->remote_url)
            ? $collection : null;
    }

    public static function sync(GatedConversation $conversation): void
    {
        if (! GatedFederationService::enabled() || $conversation->isLocal()) {
            return;
        }

        $root = $conversation->status;
        $owner = $conversation->profile;

        if (! $root || ! $root->object_url || ! $owner || ! $owner->remote_url || $owner->status !== null || $root->local
            || ! ReplyRequestValidator::sameOrigin($root->object_url, $owner->remote_url)) {
            return;
        }

        $reader = self::reader($conversation, $root);

        if ($reader === false) {
            return;
        }

        $started = now();
        $ttl = self::MAX_AGE;
        $object = self::fetch($root->object_url, $reader, $ttl);

        if (($object['type'] ?? null) === 'Tombstone' && ($object['id'] ?? null) === $root->object_url) {
            RemoteStatusDelete::dispatch($root)->onQueue('delete');

            return;
        }

        if (! $object || ! self::matchesRoot($object, $root, $conversation, $owner)) {
            return;
        }

        $collection = self::readCollection($conversation, $root, $owner, $ttl);

        if (! $collection || $collection['conversationSequence'] < $conversation->conversation_sequence) {
            return;
        }

        if (! isset($conversation->audience['published'])) {
            self::updateAudience($conversation, $object, $owner, true);
        }

        $sequence = $collection['conversationSequence'];
        $items = GatedSnapshot::read($collection, function ($url) use ($reader, &$ttl) {
            return self::fetch($url, $reader, $ttl);
        });

        if ($items === null || $ttl <= 0) {
            return;
        }

        $verified = $started->subSeconds(self::MAX_AGE - $ttl);
        $authors = [];

        foreach ($items as $id => $item) {
            $authors[$id] = self::verifyComment($item, $conversation, $root);

            if (! $authors[$id]) {
                return;
            }
        }

        try {
            DB::transaction(function () use ($conversation, $root, $owner, $items, $authors, $sequence, $verified) {
                $locked = GatedConversation::query()->lockForUpdate()->find($conversation->id);

                if (! $locked || $locked->conversation_sequence > $sequence || ! Status::whereKey($root->id)->exists()) {
                    return;
                }

                foreach (array_reverse($items, true) as $id => $item) {
                    $removed = self::removal($locked, $id);

                    if ($removed > $sequence) {
                        continue;
                    }

                    if ($removed === $sequence || ! self::admit($locked, $root, $owner, $item, $authors[$id], $sequence, $verified)) {
                        throw new \UnexpectedValueException('Inconsistent gated collection');
                    }
                }

                $missing = $locked->comments()->where('state', GatedComment::STATE_ADMITTED)
                    ->whereBetween('conversation_sequence', [1, $sequence])->whereNotIn('object_url', array_keys($items))->get();

                foreach ($missing as $gated) {
                    self::withdraw($gated, $owner, $sequence);
                }

                DB::table('gated_comment_events')->where('conversation_id', $locked->id)->where('sequence', '<=', $sequence)->delete();
                GatedConversation::query()->whereKey($locked->id)->toBase()->update([
                    'conversation_sequence' => $sequence,
                    'synced_at' => now(),
                ]);
                DB::afterCommit(fn () => GatedConversationService::forget($locked->status_id));
            });
        } catch (\UnexpectedValueException) {
            return;
        }
    }

    private static function fetch(string $url, ?Profile $reader = null, ?int &$ttl = null): ?array
    {
        if (! ReplyRequestValidator::url($url) || Helpers::isLocalDomain(ReplyRequestValidator::host($url))) {
            return null;
        }

        $data = ActivityPubFetchService::fetchRequest($url, true, [], $reader, true, $ttl);

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    private static function targetConversation(array $payload): ?GatedConversation
    {
        $target = ReplyRequestValidator::url($payload['target'] ?? null);

        $conversation = $target ? GatedConversation::query()->where('container_url', $target)->first() : null;

        return $conversation && $conversation->container_url === $target ? $conversation : null;
    }

    private static function owner(GatedConversation $conversation, array $payload, mixed $signer): ?Profile
    {
        if (! $signer instanceof Profile || (int) $conversation->profile_id !== (int) $signer->id || $signer->domain === null || $signer->status !== null) {
            return null;
        }

        return GatedFederationService::enabled() && self::validActivity($payload, $signer) ? $signer : null;
    }

    private static function remoteContext(GatedComment $gated): ?array
    {
        if (! GatedFederationService::enabled()) {
            return null;
        }

        $conversation = GatedConversation::query()->find($gated->conversation_id);
        $root = $conversation && ! $conversation->isLocal() ? Status::query()->find($conversation->status_id) : null;
        $owner = $root ? Profile::query()->find($conversation->profile_id) : null;

        if (! $root || ! $root->object_url || ! $owner || $owner->domain === null) {
            return null;
        }

        return [$conversation, $root, $owner];
    }

    private static function requestId(mixed $url): ?int
    {
        if (! is_string($url) || strlen($url) > ReplyRequestValidator::MAX_URL || ! Helpers::isLocalDomain(ReplyRequestValidator::host($url))) {
            return null;
        }

        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        return is_string($fragment) && preg_match('#^gated/requests/(\d+)(?:/\d+)?$#', $fragment, $match) ? (int) $match[1] : null;
    }

    private static function time(mixed $value): ?CarbonInterface
    {
        if (! ReplyRequestValidator::timestamp($value) || ! Helpers::validateTimestamp($value)) {
            return null;
        }

        return Carbon::parse($value)->utc();
    }
}
