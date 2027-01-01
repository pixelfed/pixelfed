<?php

namespace App\Services\Groups;

use App\Models\GroupMedia;
use App\Services\CameraService;
use App\Services\Media\CameraDetails;
use App\Services\Media\ExifData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class GroupCameraService
{
    public const string CACHE_KEY = 'pf:services:groups:camera:v1:';

    /**
     * @return array{source: array<string, mixed>|null, camera: array<string, mixed>|null, hidden: bool}
     */
    public static function state(GroupMedia $media): array
    {
        return CameraDetails::read(is_array($media->metadata) ? ($media->metadata['camera'] ?? null) : null);
    }

    public static function capture(GroupMedia $media, bool $hidden = false): void
    {
        if (! CameraDetails::enabled() || ! str_starts_with((string) $media->mime, 'image/')) {
            return;
        }

        $path = Storage::path($media->media_path);
        $source = is_file($path) ? CameraDetails::fromFile($path) : null;

        if ($source !== null) {
            self::write($media, ['source' => $source, 'camera' => $source, 'hidden' => $hidden]);
        }
    }

    public static function captureRemote(GroupMedia $media, mixed $exifData): void
    {
        if (! CameraDetails::enabled()) {
            return;
        }

        $camera = ExifData::fromActivityPub($exifData);

        if ($camera !== null) {
            self::write($media, ['source' => $camera, 'camera' => $camera, 'hidden' => false]);
        }
    }

    /**
     * @param  iterable<GroupMedia>  $media
     */
    public static function hide(iterable $media, bool $hidden): bool
    {
        $changed = false;

        foreach ($media as $item) {
            $state = self::state($item);

            if ($state['camera'] === null || $state['hidden'] === $hidden) {
                continue;
            }

            $state['hidden'] = $hidden;
            self::write($item, $state);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @return list<array{'@type': string, name: string, value: string}>
     */
    public static function exifData(GroupMedia $media): array
    {
        $state = self::state($media);

        if ($state['camera'] === null || $state['hidden'] || ! $media->local_user) {
            return [];
        }

        [$show, $date] = CameraService::shares($media->profile_id);

        return $show ? ExifData::toActivityPub($state['camera'], $date) : [];
    }

    /**
     * @return array<string, array{camera: array<string, mixed>, hidden: bool}>
     */
    public static function forPost(int|string $postId): array
    {
        $value = Cache::remember(self::CACHE_KEY.$postId, 21600, function () use ($postId) {
            $out = [];

            $rows = GroupMedia::query()
                ->where('status_id', $postId)
                ->where('is_comment', false)
                ->whereNotNull('metadata')
                ->get(['id', 'metadata']);

            foreach ($rows as $media) {
                $state = self::state($media);

                if ($state['camera'] !== null) {
                    $out[(string) $media->id] = ['camera' => $state['camera'], 'hidden' => $state['hidden']];
                }
            }

            return $out;
        });

        return is_array($value) ? $value : [];
    }

    public static function forget(int|string|null $postId): void
    {
        if ($postId) {
            Cache::forget(self::CACHE_KEY.$postId);
        }
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return array<int, mixed>
     */
    public static function apply(array $attachments, int|string $postId, int|string|null $authorId, bool $local, ?int $viewerId): array
    {
        if ($attachments === [] || ! CameraDetails::enabled()) {
            return $attachments;
        }

        $map = self::forPost($postId);

        if ($map === []) {
            return $attachments;
        }

        [$show, $date] = $local ? ($authorId ? CameraService::shares($authorId) : [false, false]) : [true, true];
        $own = $viewerId !== null && $authorId !== null && (string) $viewerId === (string) $authorId;

        foreach ($attachments as $index => $item) {
            $entry = is_array($item) && isset($item['id']) ? ($map[(string) $item['id']] ?? null) : null;

            if ($entry === null) {
                continue;
            }

            if ($entry['hidden']) {
                if ($own) {
                    $attachments[$index]['camera_hidden'] = true;
                }

                continue;
            }

            if (! $show) {
                continue;
            }

            $camera = $entry['camera'];

            if (! $date) {
                unset($camera['taken_at']);
            }

            if ($camera !== []) {
                $attachments[$index]['camera'] = $camera;
            }
        }

        return $attachments;
    }

    /**
     * @param  array{source: array<string, mixed>|null, camera: array<string, mixed>|null, hidden: bool}  $state
     */
    protected static function write(GroupMedia $media, array $state): void
    {
        $metadata = is_array($media->metadata) ? $media->metadata : [];

        $metadata['camera'] = [
            'v' => 2,
            'source' => $state['source'],
            'camera' => $state['camera'],
            'hidden' => $state['hidden'],
        ];

        $media->metadata = $metadata;
        $media->save();
    }
}
