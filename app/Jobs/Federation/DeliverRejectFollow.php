<?php

namespace App\Jobs\Federation;

use App\Federation\ActivityBuilders\RejectFollowActivityBuilder;
use App\Models\Follower;
use App\Models\Profile;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverRejectFollow implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 60;

    public $tries = 3;

    public $backoff = [60, 600];

    public function __construct(
        public int $targetId,
        public int $followerId,
        public int $followId
    ) {}

    public static function dispatchFor(Follower $follow): void
    {
        if ($follow->actor?->domain === null) {
            return;
        }

        self::dispatch((int) $follow->following_id, (int) $follow->profile_id, (int) $follow->id)->onQueue('follow');
    }

    public function handle(): void
    {
        $target = Profile::query()->whereNull(['domain', 'status'])->find($this->targetId);
        $follower = Profile::query()->whereNotNull('domain')->find($this->followerId);

        if (! $target || ! $target->private_key || ! $follower || ! $follower->inbox_url || ! $follower->remote_url) {
            return;
        }

        if (Follower::query()->where('profile_id', $follower->id)->where('following_id', $target->id)->exists()) {
            return;
        }

        Helpers::sendSignedObject(
            $target,
            $follower->sharedInbox ?? $follower->inbox_url,
            (new RejectFollowActivityBuilder)->build($target, $follower, $this->followId)
        );
    }
}
