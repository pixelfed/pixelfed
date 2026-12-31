<?php

namespace App\Services;

use App\Http\Controllers\FollowerController;
use App\Jobs\FollowPipeline\FollowPipeline;
use App\Jobs\FollowPipeline\UnfollowPipeline;
use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Services\Federation\FederationPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StarterKitFollowService
{
    public const string FOLLOWED = 'followed';

    public const string REQUESTED = 'requested';

    /**
     * @param  list<int|string>  $targetIds
     */
    public static function record(StarterKit $kit, int $followerId, array $targetIds): int
    {
        $now = now();
        $rows = array_map(fn ($id) => [
            'starter_kit_id' => (int) $kit->id,
            'profile_id' => $followerId,
            'target_id' => (int) $id,
            'created_at' => $now,
        ], array_values(array_unique(array_map('intval', $targetIds))));

        if ($rows === []) {
            return 0;
        }

        $added = DB::table('starter_kit_follows')->insertOrIgnore($rows);

        if ($added > 0) {
            StarterKit::query()->whereKey($kit->id)->increment('follows_count', $added);
        }

        return $added;
    }

    public static function followsFrom(int $followerId, int $targetId): bool
    {
        return Follower::query()->where('profile_id', $followerId)->where('following_id', $targetId)->exists()
            || FollowRequest::query()->where('follower_id', $followerId)->where('following_id', $targetId)->exists();
    }

    public static function follow(Profile $actor, Profile $target): ?string
    {
        if ((int) $actor->id === (int) $target->id || $target->status !== null || $target->moved_to_profile_id) {
            return null;
        }

        if ($target->domain && ! FederationPolicy::allows($target->domain)) {
            return null;
        }

        if (CollectionService::blocksEither((int) $actor->id, (int) $target->id)) {
            return null;
        }

        if (Follower::query()->where('profile_id', $actor->id)->where('following_id', $target->id)->exists()) {
            return null;
        }

        if (FollowRequest::query()->where('follower_id', $actor->id)->where('following_id', $target->id)->exists()) {
            return null;
        }

        $remoteFollow = config('federation.activitypub.remoteFollow') == true;

        if ($target->is_private || $target->domain) {
            FollowRequest::firstOrCreate(['follower_id' => $actor->id, 'following_id' => $target->id]);

            if ($target->domain && $remoteFollow) {
                (new FollowerController)->sendFollow($actor, $target);
            }

            $result = $target->is_private ? self::REQUESTED : self::FOLLOWED;
        } else {
            $follower = Follower::firstOrCreate(['profile_id' => $actor->id, 'following_id' => $target->id]);
            FollowPipeline::dispatch($follower)->onQueue('high');
            HomeFeedFollowSync::followed((int) $actor->id, (int) $target->id);
            $result = self::FOLLOWED;
        }

        self::forget($actor, $target);

        return $result;
    }

    public static function unfollow(Profile $actor, Profile $target): bool
    {
        if ((int) $actor->id === (int) $target->id) {
            return false;
        }

        $request = FollowRequest::query()->where('follower_id', $actor->id)->where('following_id', $target->id)->first();

        if ($request) {
            $request->delete();

            if ($target->domain && config('federation.activitypub.remoteFollow') == true) {
                (new FollowerController)->sendUndoFollow($actor, $target);
            }

            self::forget($actor, $target);

            return true;
        }

        $deleted = Follower::query()->where('profile_id', $actor->id)->where('following_id', $target->id)->delete();

        if (! $deleted) {
            return false;
        }

        app(StoryIndexService::class)->removeFollowing((int) $actor->id, (int) $target->id);
        UnfollowPipeline::dispatch($actor->id, $target->id)->onQueue('high');
        HomeFeedFollowSync::unfollowed((int) $actor->id, (int) $target->id);

        if ($target->domain && config('federation.activitypub.remoteFollow') == true) {
            (new FollowerController)->sendUndoFollow($actor, $target);
        }

        self::forget($actor, $target);

        return true;
    }

    public static function requested(int $actorId, int $targetId): bool
    {
        return FollowRequest::query()->where('follower_id', $actorId)->where('following_id', $targetId)->exists();
    }

    protected static function forget(Profile $actor, Profile $target): void
    {
        RelationshipService::refresh($actor->id, $target->id);

        foreach ([$actor, $target] as $profile) {
            Cache::forget('profile:following:'.$profile->id);
            Cache::forget('profile:followers:'.$profile->id);
            Cache::forget('profile:follower_count:'.$profile->id);
            Cache::forget('profile:following_count:'.$profile->id);
            Cache::forget('user:account:id:'.$profile->user_id);
            AccountService::del($profile->id);
        }

        Cache::forget('api:local:exp:rec:'.$actor->id);
    }
}
