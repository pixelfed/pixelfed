<?php

namespace App\Services\Groups;

use App\Models\GroupMedia;
use App\Services\HashidService;
use App\Services\Klipy\KlipyMedia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class GroupMediaService
{
    const CACHE_KEY = 'groups:media:';

    public static function path($gid, $pid, $sid = false)
    {
        if (! $gid || ! $pid) {
            return null;
        }
        $groupHashid = HashidService::encode($gid);
        $monthHash = HashidService::encode(date('Y').date('n'));
        $pid = HashidService::encode($pid);
        $sid = $sid ? HashidService::encode($sid) : false;
        $path = $sid ?
            "public/g1/{$groupHashid}/{$pid}/{$monthHash}/{$sid}" :
            "public/g1/{$groupHashid}/{$pid}/{$monthHash}";

        return $path;
    }

    public static function prepare(GroupMedia $media): void
    {
        if ($media->mime === 'image/gif') {
            GroupGifService::process($media);

            return;
        }

        if (GroupVideoService::is($media)) {
            GroupVideoService::process($media);

            return;
        }

        if (GroupPhotoService::optimize($media)) {
            return;
        }

        $local = Storage::path($media->media_path);
        $size = is_file($local) ? @getimagesize($local) : false;

        if ($size) {
            $media->width = $size[0];
            $media->height = $size[1];
            $media->save();
        }
    }

    public static function get($statusId)
    {
        return Cache::remember(self::CACHE_KEY.$statusId, 21600, function () use ($statusId) {
            /** @var Collection<int, GroupMedia> $media */
            $media = GroupMedia::whereStatusId($statusId)->orderBy('order')->get();

            return $media->map(fn (GroupMedia $item) => self::entity($item))->toArray();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function comment(int $commentId): array
    {
        return Cache::remember(self::CACHE_KEY.'c:'.$commentId, 21600, function () use ($commentId): array {
            /** @var Collection<int, GroupMedia> $items */
            $items = GroupMedia::query()
                ->where('status_id', $commentId)
                ->where('is_comment', true)
                ->orderBy('order')
                ->get();

            return $items->map(fn (GroupMedia $media) => self::entity($media))->values()->all();
        });
    }

    public static function delComment(int $commentId): void
    {
        Cache::forget(self::CACHE_KEY.'c:'.$commentId);
    }

    /**
     * @return array<string, mixed>
     */
    public static function entity(GroupMedia $media): array
    {
        $klipy = KlipyMedia::is($media);
        $gifv = GroupGifService::isGifv($media) || KlipyMedia::isGifv($media);
        $video = ! $gifv && str_starts_with((string) $media->mime, 'video/');
        $original = $media->width && $media->height ? [
            'width' => (int) $media->width,
            'height' => (int) $media->height,
            'aspect' => round($media->width / $media->height, 4),
        ] : null;
        $duration = $video ? GroupVideoService::duration($media) : null;

        if ($original !== null && $duration !== null) {
            $original['duration'] = $duration;
        }

        return [
            'id' => (string) $media->id,
            'type' => $gifv ? 'gifv' : ($video ? 'video' : 'Document'),
            'url' => $media->url(),
            'preview_url' => ($gifv || $klipy || $video) && $media->thumbnail_url ? $media->thumbnail_url : $media->url(),
            'remote_url' => $media->url,
            'description' => $media->cw_summary,
            'blurhash' => $media->blurhash ?? 'U4Rfzst8?bt7ogayj[j[~pfQ9Goe%Mj[WBay',
            'meta' => $original !== null ? ['original' => $original] : null,
        ];
    }

    public static function getMastodon($id)
    {
        $media = self::get($id);
        if (! $media) {
            return [];
        }
        $medias = collect($media)
            ->map(function ($media) {
                $mime = $media['mime'] ? explode('/', $media['mime']) : false;
                unset(
                    $media['optimized_url'],
                    $media['license'],
                    $media['is_nsfw'],
                    $media['orientation'],
                    $media['filter_name'],
                    $media['filter_class'],
                    $media['mime'],
                    $media['hls_manifest']
                );

                $media['type'] = $mime ? strtolower($mime[0]) : 'unknown';

                return $media;
            })
            ->filter(function ($m) {
                return $m && isset($m['url']);
            })
            ->values();

        return $medias->toArray();
    }

    public static function del($statusId)
    {
        return Cache::forget(self::CACHE_KEY.$statusId);
    }

    public static function activitypub($statusId)
    {
        $status = self::get($statusId);
        if (! $status) {
            return [];
        }

        return collect($status)->map(function ($s) {
            $license = isset($s['license']) && $s['license']['title'] ? $s['license']['title'] : null;

            return [
                'type' => 'Document',
                'mediaType' => $s['mime'],
                'url' => $s['url'],
                'name' => $s['description'],
                'summary' => $s['description'],
                'blurhash' => $s['blurhash'],
                'license' => $license,
            ];
        });
    }
}
