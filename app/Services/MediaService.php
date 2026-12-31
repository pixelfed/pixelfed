<?php

namespace App\Services;

use App\Models\Media;
use App\Services\ContentCredentials\ContentCredentialService;
use App\Services\Media\FocalPoint;
use App\Transformer\Api\MediaTransformer;
use App\Util\Media\License;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class MediaService
{
    const CACHE_KEY = 'status:transformer:media:attachments:';

    public static function get($statusId)
    {
        return Cache::remember(self::CACHE_KEY.$statusId, 21600, function () use ($statusId) {
            $media = Media::with('contentCredential')->whereStatusId($statusId)->orderBy('order')->get();
            if (! $media) {
                return [];
            }

            return array_map((new MediaTransformer)->transform(...), $media->all());
        });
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

                $media['type'] = ($media['type'] ?? null) === 'gifv' ? 'gifv' : ($mime ? strtolower($mime[0]) : 'unknown');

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

    public static function activitypub($statusId, $fresh = false, $profileId = null)
    {
        if ($fresh) {
            self::del($statusId);
        }

        $status = self::get($statusId);
        if (! $status) {
            return [];
        }

        $exif = $profileId ? CameraService::exifData($statusId, $profileId) : [];

        return collect($status)->map(function ($s) use ($exif) {
            $original = Arr::get($s, 'meta.original', []);
            $mime = $s['mime'] === 'image/jpg' ? 'image/jpeg' : $s['mime'];

            $res = [
                'type' => 'Document',
                'mediaType' => $mime,
                'url' => $s['url'],
                'name' => $s['description'],
                'blurhash' => $s['blurhash'],
                'focalPoint' => FocalPoint::activityPub($s),
                'width' => $original['width'] ?? null,
                'height' => $original['height'] ?? null,
            ];

            $icon = self::icon($s);
            if ($icon !== null) {
                $res['icon'] = $icon;
            }

            $license = License::uriForId(Arr::get($s, 'license.id'));
            if ($license) {
                $res['license'] = $license;
            }

            if (isset($exif[(string) $s['id']])) {
                $res['exifData'] = $exif[(string) $s['id']];
            }

            return [...$res, ...ContentCredentialService::activityPubProperties($s)];
        });
    }

    /**
     * @return array{type: string, mediaType?: string, url: string}|null
     */
    public static function icon(array $media): ?array
    {
        $url = $media['preview_url'] ?? null;

        if (! in_array($media['type'] ?? null, ['video', 'gifv'], true) || ! is_string($url) || $url === '' || str_contains($url, 'no-preview')) {
            return null;
        }

        $type = match (strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };

        return array_filter(['type' => 'Image', 'mediaType' => $type, 'url' => $url]);
    }

    /**
     * FEP-6757 license for the Note itself.
     *
     * Only set when every attachment shares the same license, otherwise the
     * per-attachment licenses are the source of truth.
     *
     * @return array{license?: string}
     */
    public static function noteLicense($statusId): array
    {
        $media = self::get($statusId);
        if (! $media) {
            return [];
        }

        $uris = collect($media)
            ->map(fn ($m) => License::uriForId(Arr::get($m, 'license.id')))
            ->unique()
            ->values();

        $uri = $uris->first();

        if ($uris->count() !== 1 || $uri === null) {
            return [];
        }

        return ['license' => $uri];
    }
}
