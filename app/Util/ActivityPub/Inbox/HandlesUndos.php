<?php

namespace App\Util\ActivityPub\Inbox;

use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Like;
use App\Models\Profile;
use App\Models\Status;
use App\Services\FollowerService;
use App\Services\ReblogService;
use App\Services\RelationshipService;
use App\Services\StatusService;
use App\Services\StoryIndexService;
use App\Util\ActivityPub\Helpers;

trait HandlesUndos
{
    public function handleUndoActivity(): void
    {
        $actor = $this->payload['actor'];
        $profile = $this->validateAndFetchActor($actor);
        $obj = $this->payload['object'];

        if (! $profile) {
            return;
        }

        if (is_string($obj) || (is_array($obj) && ! isset($obj['object']) && isset($obj['id']))) {
            $this->handleUndoFollowReference($profile, is_string($obj) ? $obj : $obj['id']);

            return;
        }

        if (! $obj || ! is_array($obj) || ! isset($obj['type'])) {
            return;
        }

        match ($obj['type']) {
            'Accept' => null,
            'Announce' => $this->handleUndoAnnounce($profile, $obj),
            'Block' => $this->handleUndoBlock($profile, $obj),
            'Follow' => $this->handleUndoFollow($profile, $obj),
            'Like' => $this->handleUndoLike($profile, $obj),
            default => null,
        };
    }

    protected function handleUndoAnnounce(Profile $profile, array $obj): void
    {
        $objectUrl = $this->objectId($obj['object'] ?? null);

        if (! $objectUrl) {
            return;
        }

        if (Helpers::validateLocalUrl($objectUrl)) {
            $parsedId = last(explode('/', $objectUrl));
            $status = Status::find($parsedId);
        } else {
            $status = Status::whereUri($objectUrl)->first();
        }

        if (! $status) {
            return;
        }

        if ($this->isDomainBlocked($status->profile_id, $profile->domain)) {
            return;
        }

        $reblogIds = Status::whereProfileId($profile->id)
            ->whereReblogOfId($status->id)
            ->pluck('id');

        if ($reblogIds->isNotEmpty()) {
            Status::whereIn('id', $reblogIds)->forceDelete();

            foreach ($reblogIds as $reblogId) {
                ReblogService::removePostReblog($status->profile_id, $reblogId);
            }

            if ($status->reblogs_count > 0) {
                $status->reblogs_count = max(0, $status->reblogs_count - $reblogIds->count());
                $status->saveQuietly();
            }

            StatusService::del($status->id);
        }

        $this->deleteNotifications([
            'profile_id' => $status->profile_id,
            'actor_id' => $profile->id,
            'action' => 'share',
            'item_id' => $status->id,
            'item_type' => Status::class,
        ]);
    }

    protected function handleUndoFollowReference(Profile $profile, mixed $followId): void
    {
        if (! is_string($followId) || ! Helpers::validateUrl($followId)) {
            return;
        }

        $request = FollowRequest::whereFollowerId($profile->id)
            ->where('activity->id', $followId)
            ->first();

        if (! $request) {
            return;
        }

        $following = Profile::find($request->following_id);

        if (! $following) {
            return;
        }

        $this->undoFollow($profile, $following);
    }

    protected function handleUndoFollow(Profile $profile, array $obj): void
    {
        $target = $this->objectId($obj['object'] ?? null);

        if (! $target) {
            return;
        }

        $following = $this->validateAndFetchActor($target);

        if (! $following) {
            return;
        }

        $this->undoFollow($profile, $following);
    }

    protected function undoFollow(Profile $profile, Profile $following): void
    {
        if ($this->isDomainBlocked($following->id, $profile->domain)) {
            return;
        }

        Follower::whereProfileId($profile->id)
            ->whereFollowingId($following->id)
            ->delete();

        app(StoryIndexService::class)->removeFollowing((int) $profile->id, (int) $following->id);

        FollowRequest::whereFollowingId($following->id)
            ->whereFollowerId($profile->id)
            ->forceDelete();

        $this->deleteNotifications([
            'profile_id' => $following->id,
            'actor_id' => $profile->id,
            'action' => 'follow',
            'item_id' => $following->id,
            'item_type' => Profile::class,
        ]);

        FollowerService::remove($profile->id, $following->id);
        RelationshipService::refresh($following->id, $profile->id);
        $this->clearAccountCache($profile->id, $following->id);
    }

    protected function handleUndoLike(Profile $profile, array $obj): void
    {
        $objectUri = $obj['object'];

        if (! is_string($objectUri)) {
            if (is_array($objectUri) && isset($objectUri['id']) && is_string($objectUri['id'])) {
                $objectUri = $objectUri['id'];
            } else {
                return;
            }
        }

        $status = Helpers::statusFirstOrFetch($objectUri);

        if (! $status instanceof Status) {
            return;
        }

        if ($this->isDomainBlocked($status->profile_id, $profile->domain)) {
            return;
        }

        $deleted = Like::whereProfileId($profile->id)
            ->whereStatusId($status->id)
            ->forceDelete();

        if ($deleted > 0 && $status->likes_count > 0) {
            $status->likes_count -= 1;
            $status->saveQuietly();
            StatusService::del($status->id);
        }

        $this->deleteNotifications([
            'profile_id' => $status->profile_id,
            'actor_id' => $profile->id,
            'action' => 'like',
            'item_id' => $status->id,
            'item_type' => Status::class,
        ]);
    }
}
