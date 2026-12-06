<?php

namespace App\Services\Groups;

use App\Jobs\GroupsPipeline\RemoteMediaCachePipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMedia;
use App\Models\GroupPost;

class GroupRemoteMediaService
{
    /**
     * @param  list<array{url: string, mime: string|null, name: string|null, width: int|null, height: int|null, blurhash: string|null}>  $images
     * @return list<int>
     */
    public static function attach(Group $group, GroupPost|GroupComment $item, array $images): array
    {
        $comment = $item instanceof GroupComment;
        $ids = [];

        foreach ($images as $index => $image) {
            $media = new GroupMedia;
            $media->group_id = $group->id;
            $media->profile_id = (int) $item->profile_id;
            $media->status_id = $item->id;
            $media->is_comment = (int) $comment;
            $media->media_path = 'remote/'.($comment ? 'c' : 'p').'/'.$item->id.'/'.($index + 1);
            $media->url = $image['url'];
            $media->cdn_url = $image['url'];
            $media->mime = $image['mime'];
            $media->width = $image['width'];
            $media->height = $image['height'];
            $media->blurhash = $image['blurhash'];
            $media->cw_summary = $image['name'];
            $media->order = $index + 1;
            $media->local_user = 0;
            $media->save();

            $ids[] = (int) $media->id;

            if (self::caches()) {
                RemoteMediaCachePipeline::dispatch((int) $media->id)->onQueue('groups');
            }
        }

        $comment ? GroupMediaService::delComment((int) $item->id) : GroupMediaService::del($item->id);

        return $ids;
    }

    public static function caches(): bool
    {
        return (bool) config_cache('pixelfed.cloud_storage') && (bool) config('media.storage.remote.cloud');
    }
}
