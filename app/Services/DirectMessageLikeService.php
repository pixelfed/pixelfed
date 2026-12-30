<?php

namespace App\Services;

use App\Exceptions\DirectMessageException;
use App\Federation\ActivityBuilders\DirectMessageActivityBuilder;
use App\Jobs\Federation\DeliverDirectMessageActivity;
use App\Jobs\PushNotificationPipeline\LikePushNotifyPipeline;
use App\Models\DmConversation;
use App\Models\DmConversationParticipant;
use App\Models\DmMessage;
use App\Models\DmMessageLike;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DirectMessageLikeService
{
    public const ACTION = 'dm.like';

    public function __construct(protected DirectMessageService $direct) {}

    public function like(DmMessage $message, Profile $liker, bool $federate = true, ?string $activityId = null): DmMessageLike
    {
        [$conversation, $author] = $this->authorize($message, $liker);

        $existing = DmMessageLike::where('message_id', $message->id)->where('profile_id', $liker->id)->first();

        if ($existing) {
            return $existing;
        }

        $participant = null;

        $like = DB::transaction(function () use ($message, $liker, $conversation, $author, $activityId, &$participant) {
            $like = DmMessageLike::query()->createOrFirst(
                ['message_id' => $message->id, 'profile_id' => $liker->id],
                ['conversation_id' => $message->conversation_id, 'ap_activity_id' => $activityId],
            );

            if (! $like->wasRecentlyCreated) {
                return $like;
            }

            DmConversation::whereKey($conversation->id)->update(['last_like_id' => $like->id]);

            $participant = $this->authorParticipant($message, $liker, $author);

            if ($participant) {
                $participant->unread_count = $participant->unread_count + 1;
                $participant->last_activity_at = now();
                $participant->save();

                $like->unread = true;
                $like->save();
            }

            return $like;
        });

        if (! $like->wasRecentlyCreated) {
            return $like;
        }

        if ($participant && $author && ! $participant->muted_at && ! $participant->hidden_at) {
            $this->notify($author, $liker, $message);
        }

        if ($federate) {
            $this->federate($like, $message, $liker, $author, false);
        }

        return $like;
    }

    public function unlike(DmMessage $message, Profile $liker, bool $federate = true): bool
    {
        $like = DmMessageLike::where('message_id', $message->id)->where('profile_id', $liker->id)->first();

        if (! $like) {
            return false;
        }

        $this->remove($like, $message);

        if ($federate) {
            $this->federate($like, $message, $liker, Profile::find($message->profile_id), true);
        }

        return true;
    }

    public function summaries(array $messageIds, int $viewerId, array $blocked = []): array
    {
        $ids = array_values(array_unique(array_map('intval', $messageIds)));

        if (empty($ids)) {
            return [];
        }

        $summaries = [];

        foreach ($ids as $id) {
            $summaries[$id] = ['likes_count' => 0, 'liked' => false, 'liked_by' => []];
        }

        DmMessageLike::whereIn('message_id', $ids)
            ->orderBy('id')
            ->get(['message_id', 'profile_id'])
            ->each(function (DmMessageLike $like) use (&$summaries, $viewerId, $blocked) {
                $profileId = (int) $like->profile_id;

                if (in_array($profileId, $blocked, true)) {
                    return;
                }

                $summary = &$summaries[(int) $like->message_id];
                $summary['likes_count']++;
                $summary['liked_by'][] = (string) $profileId;

                if ($profileId === $viewerId) {
                    $summary['liked'] = true;
                }
            });

        return $summaries;
    }

    public function summary(DmMessage $message, int $viewerId, array $blocked = []): array
    {
        return $this->summaries([$message->id], $viewerId, $blocked)[(int) $message->id];
    }

    public function lastLike(DmConversation $conversation, int $viewerId, array $blocked = []): ?array
    {
        return $this->lastLikes(collect([$conversation]), $viewerId, $blocked)[(int) $conversation->id] ?? null;
    }

    public function lastLikes(Collection $conversations, int $viewerId, array $blocked = []): array
    {
        $likeIds = $conversations->pluck('last_like_id')->filter()->all();

        if (empty($likeIds)) {
            return [];
        }

        $likes = DmMessageLike::whereIn('id', $likeIds)->get()->keyBy('id');
        $messages = DmMessage::whereIn('id', $likes->pluck('message_id')->all())->get(['id', 'profile_id'])->keyBy('id');
        $out = [];

        foreach ($conversations as $conversation) {
            $like = $likes->get($conversation->last_like_id);
            $message = $like ? $messages->get($like->message_id) : null;

            if (! $like || ! $message || in_array((int) $like->profile_id, $blocked, true)) {
                continue;
            }

            if ($conversation->last_message_at && $like->created_at && $like->created_at->lt($conversation->last_message_at)) {
                continue;
            }

            $out[(int) $conversation->id] = [
                'id' => (string) $like->id,
                'account_id' => (string) $like->profile_id,
                'message_id' => (string) $message->id,
                'message_author_id' => (string) $message->profile_id,
                'is_author' => (int) $like->profile_id === $viewerId,
                'created_at' => $like->created_at ? str_replace('+00:00', 'Z', $like->created_at->format(DATE_RFC3339_EXTENDED)) : null,
            ];
        }

        return $out;
    }

    public function likers(DmMessage $message, array $blocked = [], int $limit = 80): array
    {
        return DmMessageLike::where('message_id', $message->id)
            ->whereNotIn('profile_id', $blocked ?: [0])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function clearUnread(DmConversationParticipant $participant): int
    {
        return DmMessageLike::where('conversation_id', $participant->conversation_id)
            ->where('unread', true)
            ->whereIn('message_id', DmMessage::select('id')
                ->where('conversation_id', $participant->conversation_id)
                ->where('profile_id', $participant->profile_id))
            ->update(['unread' => false]);
    }

    public function purgeMessage(DmMessage $message): void
    {
        DmMessageLike::where('message_id', $message->id)
            ->get()
            ->each(fn (DmMessageLike $like) => $this->remove($like, $message));
    }

    public function purgeProfile(int $profileId): void
    {
        DmMessageLike::where('profile_id', $profileId)
            ->chunkById(200, function ($likes) {
                foreach ($likes as $like) {
                    $this->remove($like, DmMessage::withTrashed()->find($like->message_id));
                }
            });
    }

    public function handleRemoteUndo(Profile $actor, ?string $activityId, ?string $objectUri): bool
    {
        $like = $activityId ? DmMessageLike::whereActivityId($activityId)->first() : null;
        $message = null;

        if ($like) {
            if ((int) $like->profile_id !== (int) $actor->id) {
                return true;
            }

            $message = DmMessage::find($like->message_id);
        } elseif ($objectUri) {
            $message = $this->findMessage($objectUri);

            if (! $message) {
                return false;
            }

            $like = DmMessageLike::where('message_id', $message->id)->where('profile_id', $actor->id)->first();
        } else {
            return false;
        }

        if ($like) {
            $this->remove($like, $message);
        }

        return true;
    }

    public function findMessage(string $objectUri): ?DmMessage
    {
        $message = DmMessage::whereObjectUri($objectUri)->first();

        if ($message) {
            return $message;
        }

        $local = url('/i/dm/messages/');

        if (str_starts_with($objectUri, $local.'/')) {
            $id = substr($objectUri, strlen($local) + 1);

            return ctype_digit($id) ? DmMessage::find($id) : null;
        }

        return null;
    }

    protected function authorize(DmMessage $message, Profile $liker): array
    {
        $found = $this->direct->conversationFor($message->conversation_id, $liker->id);

        if (! $found) {
            throw new DirectMessageException('Message not found.', 404);
        }

        [$conversation, $participant] = $found;

        if (! $participant->isActive()) {
            throw new DirectMessageException('Accept this conversation to like messages in it.', 403);
        }

        $author = Profile::find($message->profile_id);

        if ($author && ($this->direct->isBlockedBy($author, $liker) || $this->direct->isBlockedBy($liker, $author))) {
            throw new DirectMessageException('Message not found.', 404);
        }

        return [$conversation, $author];
    }

    protected function authorParticipant(DmMessage $message, Profile $liker, ?Profile $author): ?DmConversationParticipant
    {
        if (! $author || (int) $author->id === (int) $liker->id || $author->domain !== null) {
            return null;
        }

        $participant = $this->direct->participant($message->conversation_id, $author->id);

        if (! $participant || ! $participant->isActive()) {
            return null;
        }

        return $participant;
    }

    protected function remove(DmMessageLike $like, ?DmMessage $message): void
    {
        DB::transaction(function () use ($like, $message) {
            $like->delete();

            if ($like->unread && $message) {
                DmConversationParticipant::where('conversation_id', $like->conversation_id)
                    ->where('profile_id', $message->profile_id)
                    ->where('unread_count', '>', 0)
                    ->decrement('unread_count');
            }

            $conversation = DmConversation::find($like->conversation_id);

            if ($conversation && (int) $conversation->last_like_id === (int) $like->id) {
                $conversation->last_like_id = DmMessageLike::where('conversation_id', $conversation->id)->max('id');
                $conversation->save();
            }
        });

        if ($message) {
            Notification::where('profile_id', $message->profile_id)
                ->where('actor_id', $like->profile_id)
                ->where('action', self::ACTION)
                ->where('item_id', $message->id)
                ->where('item_type', DmMessage::class)
                ->get()
                ->each(function (Notification $notification) {
                    NotificationService::del($notification->profile_id, $notification->id);
                    $notification->forceDelete();
                });
        }
    }

    protected function notify(Profile $author, Profile $liker, DmMessage $message): void
    {
        NotificationService::createNotification($author->id, $liker->id, self::ACTION, $message->id, DmMessage::class);

        if (! NotificationAppGatewayService::enabled() || ! PushNotificationService::check('like', $author->id)) {
            return;
        }

        $user = User::whereProfileId($author->id)->first();

        if ($user && $user->expo_token && $user->notify_enabled) {
            LikePushNotifyPipeline::dispatch($user->expo_token, $liker->username)->onQueue('pushnotify');
        }
    }

    protected function federate(DmMessageLike $like, DmMessage $message, Profile $liker, ?Profile $author, bool $undo): void
    {
        if (! $author || $liker->domain !== null || $author->domain === null || ! config('federation.activitypub.enabled')) {
            return;
        }

        $builder = app(DirectMessageActivityBuilder::class);
        $activity = $undo ? $builder->buildUndoLike($like, $message, $liker, $author) : $builder->buildLike($like, $message, $liker, $author);

        foreach ($this->direct->remoteInboxes(collect([$author])) as $inbox) {
            DeliverDirectMessageActivity::dispatch($liker->id, $inbox, $activity)->onQueue('high');
        }
    }
}
