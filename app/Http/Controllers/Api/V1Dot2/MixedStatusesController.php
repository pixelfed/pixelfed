<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\Media\AlbumVideos;
use Illuminate\Http\Request;

class MixedStatusesController extends Controller
{
    public function store(Request $request): mixed
    {
        $user = $request->user();

        abort_if(! $user || ! $user->token(), 403);
        abort_unless($user->tokenCan('write'), 403);

        $this->validate($request, [
            'media_ids' => 'required|array|min:1|max:'.(int) config_cache('pixelfed.max_album_length'),
            'media_ids.*' => 'integer|min:1|distinct',
            'in_reply_to_id' => 'prohibited',
        ]);

        $ids = $request->input('media_ids');
        $media = Media::query()
            ->where('user_id', $user->id)
            ->notInDirectMessage()
            ->whereIn('id', $ids)
            ->get();
        $attached = ! $request->hasHeader('idempotency-key') && $media->contains(fn (Media $item) => $item->status_id !== null);

        abort_if($attached || $media->count() !== count($ids), 422, 'One of these files is not available. Add it again.');
        abort_if(AlbumVideos::exceeded($media), 422, AlbumVideos::message());

        return app(StatusQuotesController::class)->store($request);
    }
}
