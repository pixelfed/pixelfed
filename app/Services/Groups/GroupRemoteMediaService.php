<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Services\Klipy\KlipyService;

class GroupRemoteMediaService
{
    /**
     * @param  list<array{url: string, mime: string|null, name: string|null, width: int|null, height: int|null, blurhash: string|null, poster?: string|null, duration?: float|null, exif?: mixed}>  $images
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

            $video = str_starts_with((string) $image['mime'], 'video/');

            if ($video) {
                $media->thumbnail_url = $image['poster'] ?? null;
                $media->metadata = ['video' => ['poster' => null, 'duration' => $image['duration'] ?? null, 'convert' => false]];
            }

            $media->save();

            if (! $video) {
                GroupCameraService::captureRemote($media, $image['exif'] ?? null);
            }

            $ids[] = (int) $media->id;

            if (! $video && ! KlipyService::isKlipyUrl($image['url'])) {
                GroupImageCopyService::queue('photo', (int) $group->id, (int) $media->id);
            }
        }

        if ($comment) {
            GroupMediaService::delComment((int) $item->id);
        } else {
            GroupMediaService::del($item->id);
            GroupCameraService::forget($item->id);
        }

        return $ids;
    }

    public static function caches(): bool
    {
        return GroupImageCopyService::enabled('photo');
    }
}
