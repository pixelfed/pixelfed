<?php

namespace App\Jobs\Federation;

use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\Status;
use App\Services\ActivityPubFetchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ConfirmForwardedDelete implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $timeout = 120;

    public $tries = 1;

    public $uniqueFor = 600;

    public function __construct(public int $statusId) {}

    public function uniqueId(): string
    {
        return (string) $this->statusId;
    }

    public function handle(): void
    {
        $status = Status::query()->find($this->statusId);

        if ($status && $status->uri && $status->object_url && self::gone($status->object_url)) {
            RemoteStatusDelete::dispatch($status)->onQueue('high');
        }
    }

    private static function gone(string $url): bool
    {
        $code = ActivityPubFetchService::status($url);

        if ($code !== 200) {
            return in_array($code, [404, 410], true);
        }

        $object = ActivityPubFetchService::fetchRequest($url, true);

        return is_array($object) && ($object['type'] ?? null) === 'Tombstone';
    }
}
