<?php

namespace App\Services\Federation;

use App\Jobs\MediaPipeline\ProcessImage;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Jobs\StatusPipeline\StatusFederationWaitPipeline;
use App\Models\Media;
use App\Models\Status;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class StatusFederationGate
{
    public const WAIT_KEY = 'pf:federation:create:waiting:';

    public const SENT_KEY = 'pf:federation:create:sent:';

    public const TTL = 86400;

    public const MAX_WAIT_SECONDS = 600;

    public const VIDEO_MIMES = ['video/mp4'];

    public static function deliver(Status $status): void
    {
        $id = (int) $status->id;

        if (Cache::has(self::SENT_KEY.$id)) {
            return;
        }

        Cache::put(self::WAIT_KEY.$id, now()->timestamp, self::TTL);

        if (self::ready($id)) {
            self::release($status);

            return;
        }

        StatusFederationWaitPipeline::dispatch($id, now()->timestamp)
            ->delay(now()->addSeconds(StatusFederationWaitPipeline::delayFor(0)));
    }

    public static function waiting(int|string|null $statusId): bool
    {
        if ($statusId === null) {
            return false;
        }

        return Cache::has(self::WAIT_KEY.$statusId) && ! Cache::has(self::SENT_KEY.$statusId);
    }

    public static function sent(int|string $statusId): bool
    {
        return Cache::has(self::SENT_KEY.$statusId);
    }

    public static function ready(int|string $statusId): bool
    {
        $media = Media::query()
            ->where('status_id', $statusId)
            ->get(['id', 'mime', 'remote_media', 'skip_optimize', 'processed_at', 'cdn_url']);

        foreach ($media as $item) {
            if (! self::mediaReady($item)) {
                return false;
            }
        }

        return true;
    }

    public static function mediaReady(Media $media): bool
    {
        if ($media->remote_media || $media->skip_optimize || ! self::processed($media->mime)) {
            return true;
        }

        if ($media->processed_at === null) {
            return false;
        }

        return ! self::uploadsToCloud() || $media->cdn_url !== null;
    }

    public static function mediaSettled(Media $media): void
    {
        $statusId = Media::query()->whereKey($media->id)->value('status_id');

        if (! $statusId || ! self::waiting($statusId) || ! self::ready($statusId)) {
            return;
        }

        $status = Status::query()->find($statusId);

        if ($status) {
            self::release($status);
        }
    }

    public static function release(Status $status, bool $timedOut = false): bool
    {
        $id = (int) $status->id;

        if (! Cache::add(self::SENT_KEY.$id, 1, self::TTL)) {
            return false;
        }

        Cache::forget(self::WAIT_KEY.$id);

        if ($timedOut) {
            Log::warning("StatusFederationGate: media for status {$id} was not ready after ".self::MAX_WAIT_SECONDS.'s, federating anyway');
        }

        Cache::forget('pf:status:ap:v1:sid:'.$id);
        Cache::forget('status:transformer:media:attachments:'.$id);
        OutboxService::forget($status->profile_id);

        StatusActivityPubDeliver::dispatch($status);

        return true;
    }

    public static function cancel(int|string $statusId): bool
    {
        if (! Cache::has(self::WAIT_KEY.$statusId) || ! Cache::add(self::SENT_KEY.$statusId, 1, self::TTL)) {
            return false;
        }

        Cache::forget(self::WAIT_KEY.$statusId);

        return true;
    }

    public static function uploadsToCloud(): bool
    {
        return (bool) config_cache('pixelfed.cloud_storage') && config('filesystems.default') === 'local';
    }

    private static function processed(?string $mime): bool
    {
        return in_array($mime, ProcessImage::ACCEPTED_MIMES, true) || in_array($mime, self::VIDEO_MIMES, true);
    }
}
