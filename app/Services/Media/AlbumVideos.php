<?php

namespace App\Services\Media;

use App\Models\Media;

class AlbumVideos
{
    public const int MAX = 20;

    public static function limit(): int
    {
        return max(1, min(self::MAX, (int) config_cache('pixelfed.max_album_videos')));
    }

    /**
     * @param  iterable<Media>  $media
     */
    public static function exceeded(iterable $media): bool
    {
        $videos = 0;

        foreach ($media as $item) {
            $videos += str_starts_with((string) $item->statusMime(), 'video/') ? 1 : 0;
        }

        return $videos > self::limit();
    }

    public static function message(): string
    {
        $limit = self::limit();

        return $limit === 1 ? 'A post can have one video.' : 'A post can have up to '.$limit.' videos.';
    }
}
