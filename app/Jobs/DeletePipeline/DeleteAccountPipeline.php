<?php

namespace App\Jobs\DeletePipeline;

use App\Jobs\Federation\FanoutAccountDeleteActivity;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Models\AccountInterstitial;
use App\Models\AccountLog;
use App\Models\Bookmark;
use App\Models\Collection;
use App\Models\CollectionItemRemoval;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\CustomFilter;
use App\Models\DirectMessage;
use App\Models\EmailPreference;
use App\Models\EmailVerification;
use App\Models\EmojiPreference;
use App\Models\FeatureAuthorization;
use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\HashtagFollow;
use App\Models\ImportPost;
use App\Models\Like;
use App\Models\MediaTag;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\OauthClient;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\Portfolio;
use App\Models\PortfolioItem;
use App\Models\Profile;
use App\Models\ProfileAlias;
use App\Models\ProfileMigration;
use App\Models\ProfileSponsor;
use App\Models\QuoteAuthorization;
use App\Models\RemoteAuth;
use App\Models\RemoteReport;
use App\Models\Report;
use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\StatusEdit;
use App\Models\StatusHashtag;
use App\Models\StatusView;
use App\Models\Story;
use App\Models\StoryView;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserFilter;
use App\Models\UserPronoun;
use App\Models\UserSetting;
use App\Services\AccountRevocationService;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\CollectionService;
use App\Services\DirectMessageService;
use App\Services\DiscoverFeedService;
use App\Services\FollowerService;
use App\Services\GatedConversationService;
use App\Services\ProfileFieldService;
use App\Services\PublicTimelineService;
use App\Services\StarterKitService;
use App\Services\SuggestionDismissalService;
use App\Services\YearReview\YearReviewService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DeleteAccountPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $user;

    public $timeout = 1800;

    public $tries = 3;

    public $maxExceptions = 1;

    public $deleteWhenMissingModels = true;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function handle()
    {
        $user = $this->user;

        // Verify user exists
        if (! $user) {
            Log::info('DeleteAccountPipeline: User no longer exists, skipping job');

            return;
        }

        // Verify user has a profile
        if (! $user->profile_id) {
            Log::info("DeleteAccountPipeline: User {$user->id} has no profile_id, skipping job");

            return;
        }

        $profile = $user->profile;
        $id = $user->profile_id;
        AccountRevocationService::revokeAll($user);
        $cloudStorageEnabled = (bool) config_cache('pixelfed.cloud_storage');
        $cloudDisk = config('filesystems.cloud');

        if ($user && $user->id && is_numeric($user->id)) {
            $directory = 'imports/'.$user->id;

            if (Storage::exists($directory)) {
                Storage::deleteDirectory($directory);
            }
        }

        if ($id && is_numeric($id)) {
            $mediaDir = 'public/m/_v2/'.$id;

            if (Storage::exists($mediaDir)) {
                Storage::deleteDirectory($mediaDir);
            }

            if ($cloudStorageEnabled && $cloudDisk) {
                if (Storage::disk($cloudDisk)->exists($mediaDir)) {
                    Storage::disk($cloudDisk)->deleteDirectory($mediaDir);
                }
            }
        }

        // chunkById, not chunk: StatusDelete soft-deletes the rows it is
        // handed, so OFFSET paging would skip half the set as the live rows
        // shift under it. Keyset paging on the monotonic id is stable.
        // chunkById, not chunk: StatusDelete soft-deletes the rows it is
        // handed, so OFFSET paging would skip half the set as the live rows
        // shift under it. Keyset paging on the monotonic id is stable.
        Status::whereProfileId($id)->chunkById(50, function ($statuses) {
            foreach ($statuses as $status) {
                StatusDelete::dispatch($status);
            }
        });

        DB::table('user_oidc_mappings')->whereUserId($user->id)->delete();

        CustomFilter::whereProfileId($id)->delete();

        EmojiPreference::query()->where('profile_id', $id)->delete();

        StatusView::whereProfileId($id)->delete();

        // Purge edit history (prior caption/CW versions). status_edits has no
        // FK/cascade and StatusEdit has no SoftDeletes, so this is a hard delete.
        StatusEdit::whereProfileId($id)->delete();

        ProfileAlias::whereProfileId($id)->delete();

        ProfileFieldService::purge((int) $id);

        ProfileMigration::whereProfileId($id)->delete();

        RemoteReport::whereAccountId($id)->delete();

        RemoteAuth::whereUserId($user->id)->delete();

        AccountLog::whereItemType(User::class)->whereItemId($user->id)->forceDelete();

        AccountInterstitial::whereUserId($user->id)->delete();

        $profile->avatar->forceDelete();

        PollVote::whereProfileId($id)->delete();

        Poll::whereProfileId($id)->delete();

        PortfolioItem::whereIn('portfolio_id', Portfolio::whereProfileId($id)->pluck('id'))->delete();
        Portfolio::whereProfileId($id)->delete();

        ImportPost::whereProfileId($id)->delete();

        MediaTag::whereProfileId($id)->delete();
        Bookmark::whereProfileId($id)->forceDelete();
        EmailVerification::whereUserId($user->id)->forceDelete();
        // Model-based delete so StatusHashtagObserver::deleted() runs and
        // decrements hashtags.cached_count (a query-builder delete bypasses it).
        StatusHashtag::whereProfileId($id)->get()->each->delete();
        DirectMessage::whereFromId($id)->orWhere('to_id', $id)->delete();
        Conversation::whereFromId($id)->orWhere('to_id', $id)->delete();
        app(DirectMessageService::class)->purgeProfile($id);
        StatusArchived::whereProfileId($id)->delete();
        UserPronoun::whereProfileId($id)->delete();
        FollowRequest::whereFollowingId($id)
            ->orWhere('follower_id', $id)
            ->forceDelete();
        Follower::whereProfileId($id)
            ->orWhere('following_id', $id)
            ->each(function ($follow) {
                FollowerService::remove($follow->profile_id, $follow->following_id);
                $follow->delete();
            });
        FollowerService::delCache($id);
        Like::whereProfileId($id)->forceDelete();
        Mention::whereProfileId($id)->forceDelete();

        StoryView::whereProfileId($id)->delete();
        Story::whereProfileId($id)->cursor()->each(function ($story) {
            $path = storage_path('app/'.$story->path);
            if (is_file($path)) {
                unlink($path);
            }
            $story->forceDelete();
        });

        UserDevice::whereUserId($user->id)->forceDelete();
        UserFilter::whereUserId($id)->forceDelete();
        FeatureAuthorization::whereProfileId($id)->delete();
        QuoteAuthorization::whereProfileId($id)->delete();
        UserSetting::whereUserId($user->id)->forceDelete();
        EmailPreference::query()->whereKey($user->id)->delete();

        Mention::whereProfileId($id)->forceDelete();
        Notification::whereProfileId($id)
            ->orWhere('actor_id', $id)
            ->forceDelete();

        Collection::whereProfileId($id)->cursor()->each(function ($collection) {
            $collection->items()->delete();
            $collection->removals()->delete();
            $collection->delete();
            CollectionService::deleteCollection($collection->id);
        });
        CollectionItemRemoval::whereProfileId($id)->delete();
        CollectionService::forgetCollectPolicy((int) $id);
        StarterKitService::purgeProfile((int) $id);
        YearReviewService::forget((int) $id);
        DiscoverFeedService::purgeProfile((int) $id);
        CircleService::purgeProfile((int) $id);
        GatedConversationService::purgeProfile((int) $id);
        SuggestionDismissalService::purgeProfile((int) $id);
        Contact::whereUserId($user->id)->delete();
        HashtagFollow::whereUserId($user->id)->delete();
        OauthClient::whereUserId($user->id)->delete();
        DB::table('oauth_access_tokens')->whereUserId($user->id)->delete();
        DB::table('oauth_auth_codes')->whereUserId($user->id)->delete();
        ProfileSponsor::whereProfileId($id)->delete();

        Report::whereUserId($user->id)->forceDelete();
        PublicTimelineService::deleteByProfileId($id);
        $this->deleteUserColumns($user);
        AccountService::del($user->profile_id);
        Profile::whereUserId($user->id)->delete();

        // Last, so remote servers only hear about it once the account is
        // really gone here. Every path that deletes a local account runs
        // this pipeline, so they all federate from this one place.
        FanoutAccountDeleteActivity::dispatch((int) $id)->onQueue('delete');
    }

    protected function deleteUserColumns($user)
    {
        DB::transaction(function () use ($user) {
            $user->status = 'deleted';
            $user->name = 'deleted';
            $user->email = $user->id;
            $user->password = '';
            $user->remember_token = null;
            $user->is_admin = false;
            $user->expo_token = null;
            $user->{'2fa_enabled'} = false;
            $user->{'2fa_secret'} = null;
            $user->{'2fa_backup_codes'} = null;
            $user->{'2fa_setup_at'} = null;
            $user->save();
        });
    }
}
