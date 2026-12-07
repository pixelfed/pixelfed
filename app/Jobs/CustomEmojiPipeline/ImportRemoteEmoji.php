<?php

namespace App\Jobs\CustomEmojiPipeline;

use App\Services\AccountService;
use App\Services\CustomEmojiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ImportRemoteEmoji implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    /**
     * @param  array<int, string>  $ids
     */
    public function __construct(public array $ids, public ?int $profileId = null) {}

    /**
     * @param  array<string, mixed>  $object
     */
    public static function dispatchFor(array $object, ?int $profileId = null): void
    {
        if ((bool) config_cache('federation.custom_emoji.enabled') === false) {
            return;
        }

        $ids = CustomEmojiService::emojiTagIds($object);

        if ($ids !== []) {
            self::dispatch($ids, $profileId)->onQueue('low');
        }
    }

    public function handle(): void
    {
        foreach (array_slice($this->ids, 0, CustomEmojiService::TAG_LIMIT) as $id) {
            CustomEmojiService::import($id);
        }

        if ($this->profileId) {
            AccountService::del($this->profileId);
        }
    }
}
