<?php

namespace App\Jobs\MediaPipeline;

use App\Models\Media;
use App\Services\Klipy\KlipyService;
use App\Services\Media\RemoteVideoPoster;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RemoteVideoPosterPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 180;

    public $uniqueFor = 3600;

    public $deleteWhenMissingModels = true;

    public function __construct(
        public Media $media,
        public ?string $poster = null,
        public bool $lookup = false,
    ) {
        $this->onQueue('mmo');
    }

    public function uniqueId(): string
    {
        return (string) $this->media->id;
    }

    public function handle(): void
    {
        $media = $this->media->fresh();

        if (! $media || ! $media->remote_media || $media->mimeType() !== 'video' || $media->thumbnail_path || $media->provider !== null || KlipyService::isKlipyUrl($media->remote_url)) {
            return;
        }

        $poster = $this->poster ?? ($this->lookup ? RemoteVideoPoster::lookup($media) : null);

        RemoteVideoPoster::store($media, $poster);
    }
}
