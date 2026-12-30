<?php

namespace App\Observers;

use App\Jobs\HomeFeedPipeline\FeedFollowPipeline;
use App\Jobs\HomeFeedPipeline\FeedUnfollowPipeline;
use App\Models\Follower;
use App\Services\Federation\ProfileBackfillService;
use App\Services\FollowerService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\StoryIndexService;

class FollowerObserver
{
    /**
     * Handle the Follower "created" event.
     *
     * @return void
     */
    public function created(Follower $follower)
    {
        FollowerService::add($follower->profile_id, $follower->following_id);
        app(StoryIndexService::class)->addFollowing($follower->profile_id, $follower->following_id);
        FeedFollowPipeline::dispatch($follower->profile_id, $follower->following_id)->onQueue('follow');
        RemoteVideoChannelService::followed($follower->following_id);
        ProfileBackfillService::followed($follower->profile_id, $follower->following_id);
    }

    /**
     * Handle the Follower "deleted" event.
     *
     * @return void
     */
    public function deleted(Follower $follower)
    {
        FollowerService::remove($follower->profile_id, (string) $follower->following_id);
        app(StoryIndexService::class)->removeFollowing($follower->profile_id, $follower->following_id);
        FeedUnfollowPipeline::dispatch($follower->profile_id, $follower->following_id)->onQueue('feed');
    }

    /**
     * Handle the Follower "force deleted" event.
     *
     * @return void
     */
    public function forceDeleted(Follower $follower)
    {
        FollowerService::remove($follower->profile_id, (string) $follower->following_id);
        app(StoryIndexService::class)->removeFollowing($follower->profile_id, $follower->following_id);
    }
}
