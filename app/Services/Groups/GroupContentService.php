<?php

namespace App\Services\Groups;

use App\Jobs\GroupsPipeline\ImageS3DeletePipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\GroupReport;
use App\Services\GroupService;
use Illuminate\Support\Facades\Storage;

class GroupContentService
{
    public static function deletePost(Group $group, GroupPost $post, int $actorId, ?string $reason = null, bool $notice = true): void
    {
        if ($notice) {
            GroupNotificationService::removed($group, $post, $actorId, $reason);
        }

        $media = GroupMedia::whereStatusId($post->id)->get();
        GroupImageCopyService::dropItems('photo', array_map('intval', $media->modelKeys()));
        GroupImageCopyService::dropItems('link', [(int) $post->id]);

        foreach ($media as $item) {
            if (Storage::exists($item->media_path)) {
                Storage::delete($item->media_path);
            }
            GroupGifService::purge($item);
            GroupVideoService::purge($item);
            ImageS3DeletePipeline::dispatch($item)->onQueue('groups');
        }

        GroupMedia::whereStatusId($post->id)->delete();
        GroupMediaService::del($post->id);
        GroupCameraService::forget($post->id);

        $comments = GroupComment::whereGroupId($group->id)->whereStatusId($post->id)->pluck('id');
        self::deleteCommentMedia($comments->all());
        GroupNotificationService::forgetPost($post, $comments);
        GroupLike::whereGroupId($group->id)->whereIn('comment_id', $comments->all())->delete();
        GroupComment::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        GroupLike::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        GroupPostHashtag::whereGroupId($group->id)->whereStatusId($post->id)->delete();
        GroupEditService::forget(GroupEditService::POST, [$post->id]);
        GroupEditService::forget(GroupEditService::COMMENT, $comments->all());

        self::closeReports($group, GroupPost::class, $post->id);
        self::closeReports($group, GroupComment::class, $comments->all());

        GroupService::log(
            $group->id,
            $actorId,
            'group:status:deleted',
            [
                'type' => $post->type,
                'status_id' => $post->id,
                'author_id' => $post->profile_id,
                'profile_id' => (string) $post->profile_id,
            ],
            GroupPost::class,
            $post->id
        );

        $post->delete();

        GroupApiService::forgetPost($group->id, $post->id);
        GroupFeedService::del($group->id, $post->id);
        GroupApiService::del($group->id);
    }

    public static function deleteComment(Group $group, GroupComment $comment, int $actorId, ?string $reason = null, bool $notice = true): void
    {
        if ($notice) {
            GroupNotificationService::removed($group, $comment, $actorId, $reason);
        }

        $post = GroupPost::whereGroupId($group->id)->find($comment->status_id);
        $parent = $comment->in_reply_to_id ? GroupComment::whereGroupId($group->id)->find($comment->in_reply_to_id) : null;

        $ids = GroupComment::whereGroupId($group->id)->whereInReplyToId($comment->id)->pluck('id')->push($comment->id);

        self::deleteCommentMedia($ids->all());

        GroupLike::whereGroupId($group->id)->whereIn('comment_id', $ids->all())->delete();
        GroupComment::whereGroupId($group->id)->whereIn('id', $ids->all())->delete();
        GroupEditService::forget(GroupEditService::COMMENT, $ids->all());

        GroupNotificationService::forgetComments($ids);

        self::closeReports($group, GroupComment::class, $ids->all());

        GroupService::log(
            $group->id,
            $actorId,
            'group:comment:deleted',
            [
                'status_id' => $comment->id,
                'author_id' => $comment->profile_id,
                'profile_id' => (string) $comment->profile_id,
            ],
            GroupComment::class,
            $comment->id
        );

        if ($post) {
            self::recount($group, $post, $parent);
        }
    }

    /**
     * @param  array<int, int|string>  $commentIds
     */
    public static function deleteCommentMedia(array $commentIds): void
    {
        if ($commentIds === []) {
            return;
        }

        $media = GroupMedia::query()->whereIn('status_id', $commentIds)->where('is_comment', true)->get();
        GroupImageCopyService::dropItems('photo', array_map('intval', $media->modelKeys()));

        foreach ($media as $item) {
            /** @var GroupMedia $item */
            if (Storage::exists($item->media_path)) {
                Storage::delete($item->media_path);
            }
            GroupGifService::purge($item);
            GroupVideoService::purge($item);
            ImageS3DeletePipeline::dispatch($item)->onQueue('groups');
            $item->delete();
        }

        foreach ($commentIds as $id) {
            GroupMediaService::delComment((int) $id);
        }
    }

    public static function deleteMedia(GroupMedia $item): void
    {
        GroupImageCopyService::dropItems('photo', [(int) $item->id]);

        if (Storage::exists($item->media_path)) {
            Storage::delete($item->media_path);
        }

        GroupGifService::purge($item);
        GroupVideoService::purge($item);
        ImageS3DeletePipeline::dispatch($item)->onQueue('groups');
        $item->delete();
    }

    public static function recount(Group $group, GroupPost $post, ?GroupComment $parent): void
    {
        $post->reply_count = GroupComment::whereGroupId($group->id)->whereStatusId($post->id)->count();
        $post->saveQuietly();

        if ($parent) {
            $parent->replies_count = GroupComment::whereGroupId($group->id)->whereInReplyToId($parent->id)->count();
            $parent->saveQuietly();
        }

        GroupApiService::forgetPost($group->id, $post->id);
    }

    public static function closeReports(Group $group, string $itemType, $itemIds): void
    {
        $ids = collect((array) $itemIds)->map(fn ($id) => (string) $id)->all();

        if (! $ids) {
            return;
        }

        GroupReport::whereGroupId($group->id)
            ->whereItemType($itemType)
            ->whereIn('item_id', $ids)
            ->update(['open' => false]);
    }
}
