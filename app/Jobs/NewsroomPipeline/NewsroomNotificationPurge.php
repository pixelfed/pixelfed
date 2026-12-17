<?php

namespace App\Jobs\NewsroomPipeline;

use App\Models\Newsroom;
use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NewsroomNotificationPurge implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 900;

    public function __construct(public int $newsId) {}

    public function handle(): void
    {
        Notification::query()
            ->where('item_type', Newsroom::class)
            ->where('item_id', $this->newsId)
            ->select(['id', 'profile_id'])
            ->chunkById(500, function ($notifications) {
                foreach ($notifications as $notification) {
                    NotificationService::del((int) $notification->profile_id, (int) $notification->id);
                }

                Notification::query()->whereIn('id', $notifications->pluck('id')->all())->delete();
            });
    }
}
