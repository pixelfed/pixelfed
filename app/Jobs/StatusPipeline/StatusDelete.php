<?php

namespace App\Jobs\StatusPipeline;

use App\Jobs\Federation\DeliverStatusDeleteActivity;
use App\Jobs\MediaPipeline\MediaDeletePipeline;
use App\Models\AccountInterstitial;
use App\Models\Bookmark;
use App\Models\CollectionItem;
use App\Models\CollectionItemRemoval;
use App\Models\DirectMessage;
use App\Models\Like;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\PortfolioItem;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\Report;
use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\StatusEdit;
use App\Models\StatusHashtag;
use App\Models\StatusView;
use App\Services\Account\AccountStatService;
use App\Services\CollectionService;
use App\Services\DirectMessageService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\OutboxService;
use App\Services\Federation\StatusFederationGate;
use App\Services\FractalService;
use App\Services\GatedConversationService;
use App\Services\NotificationService;
use App\Services\QuotePostService;
use App\Services\QuoteService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\Status\ReplyCleanupService;
use App\Services\Status\ShareCleanupService;
use App\Services\Status\StatusDeleteAudienceService;
use App\Services\Status\StatusFetcherService;
use App\Services\StatusService;
use App\Transformer\ActivityPub\Verb\DeleteNote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class StatusDelete implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $status;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    public $timeout = 300;

    public $tries = 2;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Status $status)
    {
        $this->status = $status;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $status = $this->status;

        // Verify status exists
        if (! $status) {
            Log::info('StatusDelete: Status no longer exists, skipping job');

            return;
        }

        $profile = $status->profile()->withTrashed()->first();

        // Verify profile exists
        if (! $profile) {
            Log::info("StatusDelete: Profile no longer exists for status {$status->id}, skipping job");

            return;
        }

        StatusService::del($status->id, true);

        $delivery = GatedConversationService::isGated($status)
            ? GatedFederationService::deletion($status, $profile)
            : $this->buildDelivery($status, $profile);

        $this->unlinkRemoveMedia($status);

        if ($delivery !== null) {
            DeliverStatusDeleteActivity::dispatch(
                (int) $profile->id,
                (int) $status->id,
                $delivery['activity'],
                $delivery['inboxes']
            )->onQueue('high');
        }

        if (
            in_array($status->type, AccountStatService::COUNTABLE_STATUS_TYPES)
            && ! $profile->trashed()
            && ! in_array($profile->status, AccountStatService::SKIP_RECOUNT_STATUSES, true)
        ) {
            AccountStatService::queueStatusCount($profile->id);
        }

        Cache::forget('pf:atom:user-feed:by-id:'.$status->profile_id);
        OutboxService::forget($status->profile_id);
        Cache::forget('profile:status_count:'.$status->profile_id);
    }

    protected function buildDelivery(Status $status, Profile $profile): ?array
    {
        if ((bool) config_cache('federation.activitypub.enabled') !== true || $status->local_only) {
            return null;
        }

        if ($profile->domain !== null || $profile->status !== null) {
            return null;
        }

        try {
            $status->setRelation('profile', $profile);

            $inboxes = StatusFederationGate::cancel($status->id)
                ? StatusFetcherService::inboxes($status->id)
                : StatusDeleteAudienceService::inboxes($status, $profile);

            if ($inboxes === []) {
                return null;
            }

            return [
                'activity' => FractalService::item($status, new DeleteNote),
                'inboxes' => $inboxes,
            ];
        } catch (\Throwable $e) {
            Log::warning('StatusDelete: unable to prepare federation delivery', [
                'status_id' => $status->id,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function unlinkRemoveMedia($status)
    {
        $media = Media::whereStatusId($status->id)->get();
        // Detach media from the status before dispatching deletion. status_id
        // has no FK/cascade, so it is not cleared when the status is deleted;
        // detaching here ensures the row is genuinely orphaned by the time the
        // MediaDeletePipeline guard checks it, so the delete is not skipped.
        Media::whereStatusId($status->id)->update(['status_id' => null]);
        $media->each(function ($m) {
            $m->status_id = null;
            MediaDeletePipeline::dispatch($m);
        });

        $counted = ! GatedConversationService::isComment($status) || GatedConversationService::withdrawn($status);

        if ($status->in_reply_to_id && $counted) {
            $parent = Status::find($status->in_reply_to_id);
            if ($parent) {
                Status::whereId($parent->id)->where('reply_count', '>', 0)->decrement('reply_count');
                StatusService::del($parent->id);
            }
        }

        GatedConversationService::rootDeleted($status);

        Bookmark::whereStatusId($status->id)->delete();
        QuotePostService::statusDeleted($status);
        RemoteVideoService::purge($status->id);
        ShareCleanupService::removeSharesOf($status);
        StatusFetcherService::purge($status->id);

        // FEP-044f: revoke through the QuoteService contract so a
        // Delete{QuoteAuthorization} reaches the remote quoter, who may not be
        // a follower and so misses the Delete{Status} fanout. The stamp must be
        // federated while $status still resolves: sendDelete() reads
        // $auth->status->url() and Status is soft-deleted below, so a queued
        // job would no-op. Send synchronously, then remove the rows.
        QuoteAuthorization::whereStatusId($status->id)
            ->approved()
            ->get()
            ->each(function (QuoteAuthorization $auth) {
                $auth->state = QuoteAuthorization::STATE_REVOKED;
                $auth->revoked_at = now();
                $auth->save();
                QuoteService::sendDelete($auth);
            });

        QuoteAuthorization::whereStatusId($status->id)->delete();

        CollectionItem::whereIn('object_type', ['App\Status', Status::class])
            ->whereObjectId($status->id)
            ->get()
            ->each(function ($col) {
                CollectionService::removeItem($col->collection_id, $col->object_id);
                $col->delete();
            });
        CollectionItemRemoval::whereStatusId($status->id)->delete();
        PortfolioItem::whereStatusId($status->id)->delete();

        $dmIds = DirectMessage::whereStatusId($status->id)->pluck('id');
        if ($dmIds->isNotEmpty()) {
            Notification::whereIn('item_type', ['App\DirectMessage', DirectMessage::class])
                ->whereIn('item_id', $dmIds)
                ->cursor()
                ->each(function ($not) {
                    NotificationService::del($not->profile_id, $not->id);
                    $not->forceDeleteQuietly();
                });
            DirectMessage::whereIn('id', $dmIds)->delete();
        }
        app(DirectMessageService::class)->deleteByStatusId($status->id);
        Like::whereStatusId($status->id)->delete();

        $mediaTagIds = MediaTag::where('status_id', $status->id)->pluck('id');
        if ($mediaTagIds->isNotEmpty()) {
            Notification::whereIn('item_type', ['App\MediaTag', MediaTag::class])
                ->whereIn('item_id', $mediaTagIds)
                ->cursor()
                ->each(function ($not) {
                    NotificationService::del($not->profile_id, $not->id);
                    $not->forceDeleteQuietly();
                });
            MediaTag::whereIn('id', $mediaTagIds)->delete();
        }
        Mention::whereStatusId($status->id)->forceDelete();

        // Per-row (not bulk) so NotificationObserver::forceDeleted fires and
        // NotificationService::del invalidates the 24h cached ITEM_KEY snapshot;
        // a bulk forceDelete() would leave the web feed serving the deleted
        // status as a ghost. Match the legacy 'App\Status' morph alias too.
        Notification::whereIn('item_type', ['App\Status', Status::class])
            ->where('item_id', $status->id)
            ->cursor()
            ->each(function ($not) {
                NotificationService::del($not->profile_id, $not->id);
                $not->forceDeleteQuietly();
            });

        Report::whereIn('object_type', ['App\Status', Status::class])
            ->whereObjectId($status->id)
            ->delete();

        StatusArchived::whereStatusId($status->id)->delete();
        // Purge edit history so single-status deletion doesn't leave prior
        // caption/CW versions behind (status_edits has no FK/cascade).
        StatusEdit::whereStatusId($status->id)->delete();
        // Model-based delete so StatusHashtagObserver::deleted() runs and
        // decrements hashtags.cached_count (a query-builder delete bypasses it).
        StatusHashtag::whereStatusId($status->id)->get()->each->delete();
        StatusView::whereStatusId($status->id)->delete();
        ReplyCleanupService::releaseRepliesOf($status);

        AccountInterstitial::whereIn('item_type', ['App\Status', Status::class])
            ->where('item_id', $status->id)
            ->delete();

        $statusId = $status->id;
        $status->delete();

        StatusService::del($statusId, true);

        return 1;
    }
}
