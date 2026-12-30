<?php

namespace App\Jobs\SharePipeline;

use App\Jobs\HomeFeedPipeline\FeedRemovePipeline;
use App\Models\Notification;
use App\Models\Status;
use App\Services\ActivityPubFanoutService;
use App\Services\Federation\GatedFederationService;
use App\Services\FractalService;
use App\Services\GatedConversationService;
use App\Services\LocalOnlyService;
use App\Services\ReblogService;
use App\Services\StatusService;
use App\Transformer\ActivityPub\Verb\UndoAnnounce;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UndoSharePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $status;

    public $deleteWhenMissingModels = true;

    public function __construct(Status $status)
    {
        $this->status = $status;
    }

    public function handle()
    {
        $status = $this->status;
        $actor = $status->profile;
        $parent = Status::find($status->reblog_of_id);

        FeedRemovePipeline::dispatch($status->id, $status->profile_id)->onQueue('feed');

        if ($parent) {
            $target = $parent->profile_id;
            ReblogService::removePostReblog($parent->profile_id, $status->id);

            if ($parent->reblogs_count > 0) {
                $parent->reblogs_count = $parent->reblogs_count - 1;
                $parent->save();
                StatusService::del($parent->id);
            }

            $notification = Notification::whereProfileId($target)
                ->whereActorId($status->profile_id)
                ->whereAction('share')
                ->whereItemId($status->reblog_of_id)
                ->whereItemType(Status::class)
                ->first();

            if ($notification) {
                $notification->forceDelete();
            }
        }

        if ($status->uri != null) {
            return;
        }

        if (config('app.env') !== 'production' || (bool) config_cache('federation.activitypub.enabled') === false) {
            return $status->delete();
        }

        return $this->remoteAnnounceDeliver();
    }

    public function remoteAnnounceDeliver()
    {
        if (config('app.env') !== 'production' || (bool) config_cache('federation.activitypub.enabled') === false) {
            $this->status->delete();

            return 1;
        }

        $status = $this->status;
        $profile = $status->profile;

        if ($status->local_only || LocalOnlyService::is($status->reblog_of_id)) {
            $status->delete();

            return 1;
        }

        $root = $status->parent();
        $audience = $root && GatedConversationService::isGated($root)
            ? GatedFederationService::rootInboxes($root)
            : $status->profile->getAudienceInbox();

        if (empty($audience) || $status->scope != 'public') {
            if ($root && GatedConversationService::isGated($root)) {
                $status->delete();
            }

            return 1;
        }

        $activity = FractalService::item($status, new UndoAnnounce);
        ActivityPubFanoutService::dispatch($profile, $activity, $audience);

        $status->delete();

        return 1;
    }
}
