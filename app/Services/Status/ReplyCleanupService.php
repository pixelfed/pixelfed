<?php

namespace App\Services\Status;

use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Status;
use App\Services\GatedConversationService;
use App\Services\StatusService;
use Illuminate\Support\Facades\DB;

/**
 * What happens to the replies of a status that is being deleted.
 *
 * Both delete pipelines used to set in_reply_to_id to null on every reply.
 * Every timeline and profile query reads "in_reply_to_id is null" as
 * "top-level post", so each deleted status turned its replies into posts.
 */
class ReplyCleanupService
{
    public static function preserveGatedReplies(Status $parent, GatedConversation $conversation): void
    {
        if (! GatedConversationService::isComment($parent) || $parent->id === $conversation->status_id) {
            return;
        }

        DB::transaction(function () use ($parent, $conversation) {
            $moved = 0;
            Status::query()->where('in_reply_to_id', $parent->id)
                ->where('scope', GatedConversationService::SCOPE)
                ->whereIn('id', $conversation->comments()->select('status_id'))
                ->lockForUpdate()->chunkById(200, function ($children) use ($parent, $conversation, &$moved) {
                    $ids = $children->modelKeys();
                    $moved += $conversation->comments()->whereIn('status_id', $ids)
                        ->where('state', GatedComment::STATE_ADMITTED)->count();

                    Status::query()->whereKey($ids)->where('in_reply_to_id', $parent->id)->update([
                        'in_reply_to_id' => $conversation->status_id,
                        'in_reply_to_profile_id' => $conversation->profile_id,
                    ]);

                    foreach ($ids as $id) {
                        StatusService::del($id);
                    }
                });

            if ($moved) {
                Status::query()->whereKey($conversation->status_id)->update([
                    'reply_count' => DB::raw('COALESCE(reply_count, 0) + '.$moved),
                ]);
                Status::query()->whereKey($parent->id)->update(['reply_count' => 0]);
                StatusService::del($conversation->status_id);
                StatusService::del($parent->id);
            }
        });
    }

    /**
     * Call right before the parent row is removed.
     */
    public static function releaseRepliesOf(Status $parent): void
    {
        if (GatedConversationService::isComment($parent)) {
            $conversation = GatedComment::query()->where('status_id', $parent->id)->first()?->conversation;

            $conversation ??= GatedComment::query()
                ->whereIn('status_id', Status::query()->select('id')->where('in_reply_to_id', $parent->id)
                    ->where('scope', GatedConversationService::SCOPE))
                ->first()?->conversation;

            if ($conversation) {
                self::preserveGatedReplies($parent, $conversation);
            }
        }

        // Remote replies are cached copies of objects that still exist at
        // their origin. A reply without its parent has nowhere to render
        // here, so the copy goes too. in_reply_to_id is left untouched until
        // the job runs: a reply that briefly points at a missing parent stays
        // hidden, a reply set to null would leak into feeds. Each deletion
        // runs this again, so nested remote replies follow on their own.
        Status::whereInReplyToId($parent->id)
            ->whereNotNull('uri')
            ->chunkById(200, function ($replies) {
                foreach ($replies as $reply) {
                    RemoteStatusDelete::dispatch($reply)->onQueue('delete');
                }
            });

        // Local replies are a local user's content and are not ours to
        // remove because someone else deleted the post above them. They are
        // detached, as before. Feeds and profile grids only list media
        // types, so a text comment does not surface as a post. A reply that
        // carries media (possible through the Mastodon API) does end up on
        // its author's own profile, which is acceptable for their own media.
        Status::whereInReplyToId($parent->id)
            ->whereNull('uri')
            ->update(['in_reply_to_id' => null]);
    }
}
