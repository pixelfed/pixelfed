<?php

namespace App\Services\Status;

use App\Jobs\HomeFeedPipeline\FeedRemovePipeline;
use App\Jobs\HomeFeedPipeline\FeedRemoveRemotePipeline;
use App\Models\Profile;
use App\Models\Status;
use App\Services\ReblogService;
use App\Services\StatusService;

class ShareCleanupService
{
    public static function removeSharesOf(Status $status): int
    {
        $removed = 0;

        Status::query()
            ->where('reblog_of_id', $status->id)
            ->where('type', 'share')
            ->chunkById(200, function ($shares) use ($status, &$removed) {
                $local = Profile::query()
                    ->whereIn('id', $shares->pluck('profile_id')->unique()->all())
                    ->whereNull('domain')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($shares as $share) {
                    $mine = in_array((int) $share->profile_id, $local, true);

                    if ($mine) {
                        ReblogService::del($share->profile_id, $status->id);
                        FeedRemovePipeline::dispatch($share->id, $share->profile_id)->onQueue('feed');
                    } else {
                        FeedRemoveRemotePipeline::dispatch($share->id, $share->profile_id)->onQueue('feed');
                    }

                    ReblogService::removePostReblog($status->profile_id, $share->id);
                    StatusService::del($share->id, true);
                    $share->delete();
                    $removed++;
                }
            });

        return $removed;
    }
}
