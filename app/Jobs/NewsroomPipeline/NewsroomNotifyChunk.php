<?php

namespace App\Jobs\NewsroomPipeline;

use App\Models\Newsroom;
use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NewsroomNotifyChunk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 300;

    /**
     * @param  array<int, int>  $profileIds
     */
    public function __construct(public int $newsId, public int $actorId, public array $profileIds) {}

    public function handle(): void
    {
        if (! Newsroom::query()->whereKey($this->newsId)->whereNotNull('published_at')->exists()) {
            return;
        }

        $existing = Notification::query()
            ->where('item_type', Newsroom::class)
            ->where('item_id', $this->newsId)
            ->whereIn('profile_id', $this->profileIds)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach (array_diff($this->profileIds, $existing) as $profileId) {
            $notification = new Notification;
            $notification->profile_id = $profileId;
            $notification->actor_id = $this->actorId;
            $notification->action = 'newsroom';
            $notification->item_type = Newsroom::class;
            $notification->item_id = $this->newsId;
            $notification->save();
        }
    }
}
