<?php

namespace App\Jobs\RemoteVideoPipeline;

use App\Models\Profile;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\RemoteVideos\VideoObjectParser;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class BackfillChannelVideos implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 300;

    public $uniqueFor = 900;

    public function __construct(public int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function handle(): void
    {
        $profile = Profile::query()->whereNull('status')->find($this->profileId);

        if (! $profile || $profile->domain === null || ! RemoteVideoChannelService::isChannel($profile->id)) {
            return;
        }

        $objects = [];

        foreach (RemoteVideoChannelService::outboxVideoIds($profile) as $id) {
            $object = Helpers::fetchFromUrl($id);

            if (! is_array($object) || ! VideoObjectParser::isVideo($object) || ($object['id'] ?? null) !== $id) {
                continue;
            }

            $objects[] = $object;
        }

        usort($objects, fn (array $a, array $b) => strcmp((string) ($b['published'] ?? ''), (string) ($a['published'] ?? '')));

        foreach (array_slice($objects, 0, RemoteVideoChannelService::BACKFILL_LIMIT) as $object) {
            RemoteVideoService::store($object);
        }
    }
}
