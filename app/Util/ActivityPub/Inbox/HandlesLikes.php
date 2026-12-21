<?php

namespace App\Util\ActivityPub\Inbox;

use App\Federation\Handlers\DirectMessageHandler;
use App\Jobs\LikePipeline\LikePipeline;
use App\Models\Like;
use App\Models\Status;
use App\Services\CircleService;
use App\Services\FollowerService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;

trait HandlesLikes
{
    public function handleLikeActivity(): void
    {
        $actor = $this->payload['actor'];

        if (! Helpers::validateUrl($actor)) {
            return;
        }

        $profile = $this->validateAndFetchActor($actor);
        $obj = $this->payload['object'];

        if (! Helpers::validateUrl($obj)) {
            return;
        }

        $activityId = is_string($this->payload['id'] ?? null) ? $this->payload['id'] : null;

        if ($profile && app(DirectMessageHandler::class)->handleLike($profile, $obj, $activityId)) {
            return;
        }

        $status = Helpers::statusFirstOrFetch($obj);

        if (! $status || ! $profile || $status->local_only) {
            return;
        }

        if ($this->isDomainBlocked($status->profile_id, $profile->domain)) {
            return;
        }

        if ($this->isUserBlocked($status->profile_id, $profile->id)) {
            return;
        }

        $conversation = GatedConversationService::conversationFor($status);

        if ($conversation !== null || GatedConversationService::isComment($status)) {
            if (
                $conversation === null
                || $conversation['container_url'] !== null
                || GatedConversationService::blocked($conversation, $profile)
                || (GatedConversationService::isComment($status) && ! GatedConversationService::isAdmittedComment($status->id))
                || (
                    $conversation['circle_id']
                    && ! CircleService::canInteract(CircleService::circle($conversation['circle_id']), (int) $conversation['profile_id'], (int) $profile->id)
                    && CircleService::isScope(Status::query()->whereKey($conversation['status_id'])->value('scope'))
                )
            ) {
                return;
            }
        } elseif (($status->local || $status->uri === null) && $status->scope !== 'public' && $status->scope !== 'unlisted') {
            if ($status->scope === 'private') {
                if (! FollowerService::follows($profile->id, $status->profile_id)) {
                    return;
                }
            } else {
                // direct posts are not likeable from federation, matching the
                // local favourite endpoint which only permits public, unlisted,
                // or followed-private likes for a non-owner
                return;
            }
        }

        $like = Like::firstOrCreate([
            'profile_id' => $profile->id,
            'status_id' => $status->id,
        ]);

        if ($like->wasRecentlyCreated == true) {
            $status->likes_count = $status->likes_count + 1;
            $status->save();
            LikePipeline::dispatch($like);
        }
    }
}
