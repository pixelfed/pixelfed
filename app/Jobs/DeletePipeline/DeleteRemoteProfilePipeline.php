<?php

namespace App\Jobs\DeletePipeline;

use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\Avatar;
use App\Models\Conversation;
use App\Models\DirectMessage;
use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Like;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\Report;
use App\Models\Status;
use App\Models\StatusEdit;
use App\Models\Story;
use App\Models\StoryView;
use App\Models\UserFilter;
use App\Services\AccountService;
use App\Services\ActorKeyService;
use App\Services\CircleService;
use App\Services\DirectMessageService;
use App\Services\GatedConversationService;
use App\Services\ProfileFieldService;
use App\Services\RemoteCollectionService;
use App\Services\StarterKitService;
use App\Services\SuggestionDismissalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DeleteRemoteProfilePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $profile;

    public $timeout = 900;

    public $tries = 3;

    public $maxExceptions = 1;

    public $deleteWhenMissingModels = true;

    public function __construct(Profile $profile)
    {
        $this->profile = $profile;
    }

    public function handle()
    {
        $profile = $this->profile;

        // Verify profile exists
        if (! $profile) {
            Log::info('DeleteRemoteProfilePipeline: Profile no longer exists, skipping job');

            return null;
        }

        $pid = $profile->id;

        if ($profile->domain == null || $profile->private_key) {
            return null;
        }

        $profile->status = 'delete';
        $profile->save();

        AccountService::del($pid);
        RemoteCollectionService::purgeForProfile($pid);
        StarterKitService::purgeProfile((int) $pid);
        CircleService::purgeProfile((int) $pid);
        GatedConversationService::purgeProfile((int) $pid);
        SuggestionDismissalService::purgeProfile((int) $pid);

        // Delete statuses. chunkById, not chunk: RemoteStatusDelete
        // soft-deletes the rows it is handed, so OFFSET paging would skip rows
        // as the live set shrinks. Keyset paging on the monotonic id is stable.
        Status::whereProfileId($pid)
            ->chunkById(50, function ($statuses) {
                foreach ($statuses as $status) {
                    RemoteStatusDelete::dispatch($status)->onQueue('delete');
                }
            });

        // Safety net: purge any edit-history rows for this profile in case a
        // per-status delete job was skipped or failed (mirrors DeleteAccountPipeline).
        StatusEdit::whereProfileId($pid)->delete();

        // Delete Poll Votes
        PollVote::whereProfileId($pid)->delete();

        // Delete Polls
        Poll::whereProfileId($pid)->delete();

        // Delete Avatar
        $profile->avatar->forceDelete();

        // Delete media tags
        MediaTag::whereProfileId($pid)->delete();

        // Delete DMs
        DirectMessage::whereFromId($pid)->orWhere('to_id', $pid)->delete();
        Conversation::whereFromId($pid)->orWhere('to_id', $pid)->delete();
        app(DirectMessageService::class)->purgeProfile($pid);

        // Delete FollowRequests
        FollowRequest::whereFollowingId($pid)
            ->orWhere('follower_id', $pid)
            ->delete();

        // Delete relationships
        Follower::whereProfileId($pid)
            ->orWhere('following_id', $pid)
            ->delete();

        // Delete likes
        Like::whereProfileId($pid)->forceDelete();

        // Delete Story Views + Stories
        StoryView::whereProfileId($pid)->delete();
        Story::whereProfileId($pid)->cursor()->each(function ($story) {
            $path = storage_path('app/'.$story->path);
            if (is_file($path)) {
                unlink($path);
            }
            $story->forceDelete();
        });

        // Delete mutes/blocks. Per-row delete (not a bulk ->delete()) so the
        // UserFilterObserver fires and UserFilterService::unmute()/unblock()
        // clears each muting/blocking user's Redis cache; a bulk delete would
        // leave stale entries (and inflated mute/block counts) for up to the
        // 90-day cache TTL. chunkById is safe while deleting.
        UserFilter::whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereFilterableId($pid)
            ->chunkById(100, function ($filters) {
                foreach ($filters as $filter) {
                    $filter->delete();
                }
            });

        // Delete mentions
        Mention::whereProfileId($pid)->forceDelete();

        // Delete quote approval stamps issued to this actor
        QuoteAuthorization::whereActorId($pid)->delete();

        ProfileFieldService::purge((int) $pid);

        // Delete notifications. chunkById, not chunk: the loop force-deletes
        // rows, so OFFSET paging would skip half of them. The profile/actor
        // match is grouped so chunkById's appended id constraint ANDs against
        // the whole predicate instead of only the actor_id branch.
        Notification::where(function ($query) use ($pid) {
            $query->where('profile_id', $pid)
                ->orWhere('actor_id', $pid);
        })
            ->chunkById(50, function ($notifications) {
                foreach ($notifications as $n) {
                    $n->forceDelete();
                }
            });

        // Delete reports
        Report::whereProfileId($pid)->orWhere('reported_profile_id', $pid)->forceDelete();

        // Delete profile
        ActorKeyService::forgetRemote($pid);

        // Another Delete for the same actor may have removed the row already.
        Profile::find($profile->id)?->delete();

        return 1;
    }
}
