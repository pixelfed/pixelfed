<?php

namespace App\Jobs\MediaPipeline;

use App\Models\Media;
use App\Services\StatusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MediaSyncLicensePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;

    protected $licenseId;

    public function __construct($userId, $licenseId)
    {
        $this->userId = $userId;
        $this->licenseId = $licenseId;
    }

    public function handle()
    {
        $licenseId = $this->licenseId;
        $userId = $this->userId;

        // Verify required data exists
        if (! $licenseId) {
            Log::info('MediaSyncLicensePipeline: License ID not provided, skipping job');

            return 1;
        }
        if (! $userId) {
            Log::info('MediaSyncLicensePipeline: User ID not provided, skipping job');

            return 1;
        }

        Media::whereUserId($this->userId)
            ->chunk(100, function ($medias) use ($licenseId): void {
                foreach ($medias as $media) {
                    $media->license = $licenseId;
                    $media->save();
                    Cache::forget('status:transformer:media:attachments:'.$media->status_id);
                    StatusService::del($media->status_id);
                }
            });

        return null;
    }
}
