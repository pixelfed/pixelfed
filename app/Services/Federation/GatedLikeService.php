<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\LikePipeline\LikePipeline;
use App\Models\Like;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\GatedConversationService;
use App\Services\QuotePostService;
use App\Services\StatusService;
use App\Services\UserFilterService;
use App\Transformer\ActivityPub\Verb\Like as LikeTransformer;
use App\Transformer\ActivityPub\Verb\UndoLike;
use App\Util\ActivityPub\Helpers;
use Closure;
use Illuminate\Support\Facades\DB;

final class GatedLikeService
{
    public static function allowed(Status $status, Profile $actor): bool
    {
        $conversation = GatedConversationService::conversationFor($status);

        if (! $conversation || $actor->status !== null
            || (GatedConversationService::isComment($status) && ! GatedConversationService::isAdmittedComment($status->id))
            || GatedConversationService::blocked($conversation, $actor)) {
            return false;
        }

        $root = (int) $status->id === $conversation['status_id'] ? $status : Status::find($conversation['status_id']);

        return $root && GatedConversationService::isRootScope($root->scope)
            && (! $root->local_only || ! $actor->domain)
            && GatedConversationService::rootVisibleTo($root, (int) $actor->id)
            && (! CircleService::isScope($root->scope) || CircleService::canInteract(
                CircleService::postCircle($root->id), (int) $root->profile_id, (int) $actor->id
            ))
            && ! in_array($actor->id, (array) UserFilterService::blocks($status->profile_id))
            && (! $actor->domain || ! AccountService::blocksDomain($status->profile_id, $actor->domain));
    }

    public static function deliver(Like $like, bool $undo = false): void
    {
        $actor = $like->actor;
        $status = $like->status;
        $conversation = GatedConversationService::conversationFor($status);
        $owner = $conversation ? Profile::find($conversation['profile_id']) : null;

        if (! $owner || ! $status || ! $actor || $actor->domain || ! GatedFederationService::enabled()
            || (! $undo && ! self::allowed($status, $actor))
            || (! $owner->domain && ! $status->profile?->domain)) {
            return;
        }

        $object = ($undo ? new UndoLike : new LikeTransformer)->transform($like);
        $object['to'] = $owner->permalink();
        $signed = GatedProofService::sign($object, $actor);

        if ($owner->domain) {
            self::send($actor, $owner, $signed);
        } else {
            self::forward($owner, $status, $signed);
        }
    }

    public static function currentDelivery(array $payload, Profile $from, Profile $to): bool
    {
        $wrapped = $payload['type'] === 'Announce';
        $activity = $wrapped ? $payload['object'] : $payload;
        $undo = $activity['type'] === 'Undo';
        $original = $undo ? $activity['object'] : $activity;
        $url = is_array($original) ? ($original['object'] ?? null) : null;
        $url = ReplyRequestValidator::url(is_array($url) ? ($url['id'] ?? null) : $url);
        if ($url) {
            $status = Helpers::findExistingStatus($url);
        } elseif ($undo && is_string($original)) {
            $status = Status::find(DB::table('gated_like_receipts')->where('activity_key', hash('sha256', $original))->value('status_id'));
        } else {
            return false;
        }

        $conversation = GatedConversationService::conversationFor($status);
        if (! $conversation || ! GatedFederationService::enabled() || $to->status !== null
            || $conversation['profile_id'] !== (int) ($wrapped ? $from->id : $to->id)) {
            return false;
        }

        if ($wrapped && ((int) $status->profile_id !== (int) $to->id || ! self::allowed($status, $to))) {
            return false;
        }

        if ($undo) {
            return true;
        }

        if (! $wrapped && ! self::allowed($status, $from)) {
            return false;
        }

        $likes = Like::query()->where('status_id', $status->id);
        if ($wrapped && ! Helpers::isLocalDomain(ReplyRequestValidator::host($activity['actor']))) {
            return $likes->whereIn('id', DB::table('gated_like_receipts')->select('like_id')
                ->where('activity_key', hash('sha256', $activity['id'])))->exists();
        }

        $id = last(explode('#likes/', $activity['id']));

        return ctype_digit($id) && $likes->whereKey($id)->exists();
    }

    public static function process(array $payload, Closure $resolve, ?Status $status = null): bool
    {
        $wrapped = ($payload['type'] ?? null) === 'Announce';
        $activity = $wrapped ? ($payload['object'] ?? null) : $payload;

        if (! is_array($activity) || ! in_array($activity['type'] ?? null, ['Like', 'Undo'], true)) {
            return false;
        }

        $undo = $activity['type'] === 'Undo';
        $original = $undo ? ($activity['object'] ?? null) : $activity;
        $likeUrl = ReplyRequestValidator::url(is_array($original) ? ($original['id'] ?? null) : $original);
        $object = is_array($original) ? ($original['object'] ?? null) : null;
        $url = ReplyRequestValidator::url(is_array($object) ? ($object['id'] ?? null) : $object);

        if (is_array($original) && ($original['type'] ?? null) !== 'Like') {
            return false;
        }

        if ($undo && $likeUrl && ! $url) {
            $statusId = DB::table('gated_like_receipts')->where('activity_key', hash('sha256', $likeUrl))->value('status_id');
            $status = $statusId ? Status::find($statusId) : null;
        } else {
            $status ??= $url ? Helpers::findExistingStatus($url) : null;
        }

        if (! $status || ! GatedConversationService::isGated($status)) {
            return false;
        }

        $conversation = GatedConversationService::conversationFor($status);
        $owner = $conversation ? Profile::find($conversation['profile_id']) : null;
        $actorUrl = ReplyRequestValidator::url($activity['actor'] ?? null);
        $signer = $resolve();

        if (! GatedFederationService::enabled() || ! $owner || ! $actorUrl || ! $likeUrl
            || ! $signer instanceof Profile || ! $signer->domain || $signer->status !== null
            || ! ReplyRequestValidator::activity($payload, $signer->permalink()) || ! ReplyRequestValidator::activity($activity, $actorUrl)
            || ! ReplyRequestValidator::sameOrigin($likeUrl, $actorUrl)
            || ((! $undo || $url !== null) && $url !== QuotePostService::objectUrl($status))
            || (is_array($original) && ($original['actor'] ?? null) !== $actorUrl)
            || ! self::onlyTo($activity, $owner->permalink())) {
            return true;
        }

        if ($wrapped) {
            if ((int) $signer->id !== (int) $owner->id || ! GatedConversationService::isComment($status)
                || ! $status->profile || $status->profile->domain || ! self::onlyTo($payload, $status->profile->permalink())
                || ! self::allowed($status, $status->profile) || ! isset($activity['proof'])) {
                return true;
            }

            $actor = Helpers::profileFetch($actorUrl);
        } else {
            if ($owner->domain || $signer->permalink() !== $actorUrl) {
                return true;
            }

            $actor = $signer;
        }

        if (! $actor || $actor->permalink() !== $actorUrl || (! $undo && ! self::allowed($status, $actor))) {
            return true;
        }

        $proved = isset($activity['proof']) && GatedProofService::verify($activity, $actor);

        if (($wrapped || isset($activity['proof'])) && ! $proved) {
            return true;
        }

        $accepted = self::apply($status, $actor, $likeUrl, $undo);

        if ($accepted && ! $wrapped && $proved && GatedConversationService::isComment($status)) {
            self::forward($owner, $status, $activity);
        }

        return true;
    }

    private static function onlyTo(array $activity, string $recipient): bool
    {
        return ReplyRequestValidator::addresses($activity['to'] ?? $recipient) === [$recipient]
            && ReplyRequestValidator::addresses($activity['cc'] ?? []) === []
            && ! array_intersect(['bto', 'bcc', 'audience'], array_keys($activity));
    }

    private static function apply(Status $status, Profile $actor, string $likeUrl, bool $undo): bool
    {
        return DB::transaction(function () use ($status, $actor, $likeUrl, $undo) {
            $locked = Status::query()->lockForUpdate()->find($status->id);

            if (! $locked) {
                return false;
            }

            $key = hash('sha256', $likeUrl);
            $query = DB::table('gated_like_receipts')->where('activity_key', $key);
            $receipt = $query->lockForUpdate()->first();
            $pair = ['profile_id' => $actor->id, 'status_id' => $status->id];

            if ($receipt && ((int) $receipt->status_id !== (int) $status->id || (int) $receipt->profile_id !== (int) $actor->id)) {
                return false;
            }

            if ($undo) {
                if (! $receipt) {
                    DB::table('gated_like_receipts')->insertOrIgnore(['activity_key' => $key, ...$pair]);

                    return false;
                }

                if (! $receipt->like_id) {
                    return false;
                }

                $query->update(['like_id' => null]);
                $like = Like::where($pair)->find($receipt->like_id);
                if (! $like) {
                    return false;
                }

                $like->forceDelete();
                Status::whereKey($status->id)->where('likes_count', '>', 0)->decrement('likes_count');
                Notification::where('profile_id', $status->profile_id)->where('actor_id', $actor->id)
                    ->where('item_id', $status->id)->where('item_type', Status::class)
                    ->where('action', 'like')->get()->each->forceDelete();
            } else {
                if ($receipt || ! DB::table('gated_like_receipts')->insertOrIgnore(['activity_key' => $key, ...$pair])) {
                    return false;
                }

                if ($actor->domain) {
                    $like = Like::firstOrCreate($pair, ['status_profile_id' => $status->profile_id, 'is_comment' => (int) GatedConversationService::isComment($status)]);
                    if (! $like->wasRecentlyCreated) {
                        return false;
                    }

                    $locked->increment('likes_count');
                } else {
                    $like = Like::where($pair)->first();
                    if (! $like || $actor->permalink('#likes/'.$like->id) !== $likeUrl) {
                        return false;
                    }
                }

                $query->update(['like_id' => $like->id]);
                LikePipeline::dispatch($like, true)->afterCommit();
            }

            StatusService::del($status->id);

            return true;
        });
    }

    private static function forward(Profile $owner, Status $status, array $activity): void
    {
        $commenter = $status->profile;

        if (! $commenter?->domain || ! self::allowed($status, $commenter)) {
            return;
        }

        self::send($owner, $commenter, [
            '@context' => GatedFederationService::AS_CONTEXT,
            'id' => $owner->permalink('/forwarded-likes/'.hash('sha256', $activity['id'])),
            'type' => 'Announce',
            'actor' => $owner->permalink(),
            'to' => $commenter->permalink(),
            'object' => $activity,
        ]);
    }

    private static function send(Profile $from, Profile $to, array $activity): void
    {
        DeliverGatedActivity::dispatch((int) $from->id, (int) $to->id, $activity)->onQueue('high')->afterCommit();
    }
}
