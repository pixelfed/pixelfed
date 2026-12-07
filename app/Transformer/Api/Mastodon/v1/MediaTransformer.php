<?php

namespace App\Transformer\Api\Mastodon\v1;

use App\Models\Media;
use App\Services\Media\FocalPoint;
use League\Fractal;

class MediaTransformer extends Fractal\TransformerAbstract
{
    public function transform(Media $media): array
    {
        $res = [
            'id' => (string) $media->id,
            'type' => $media->is_gifv ? 'gifv' : lcfirst($media->activityVerb()),
            'url' => $media->url(),
            'preview_url' => $media->thumbnailUrl(),
            'remote_url' => $media->remote_url,
            'text_url' => $media->url(),
            'description' => $media->caption,
            'blurhash' => $media->blurhash ?? 'U4Rfzst8?bt7ogayj[j[~pfQ9Goe%Mj[WBay',
        ];

        if ($media->width && $media->height) {
            $res['meta'] = [
                'focus' => FocalPoint::forApi($media),
                'original' => [
                    'width' => $media->width,
                    'height' => $media->height,
                    'size' => "{$media->width}x{$media->height}",
                    'aspect' => $media->width / $media->height,
                ],
            ];
        } elseif (FocalPoint::isSet($media)) {
            $res['meta'] = ['focus' => FocalPoint::forApi($media)];
        }

        return $res;
    }
}
