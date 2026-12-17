<?php

namespace App\Jobs\NewsroomPipeline;

use App\Models\Newsroom;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NewsroomNotify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CHUNK = 500;

    public $tries = 1;

    public $timeout = 900;

    public function __construct(public int $newsId) {}

    public static function schedule(Newsroom $post): void
    {
        if (! $post->notify || $post->notified_at || ! $post->published_at) {
            return;
        }

        $job = self::dispatch((int) $post->id)->onQueue('low');

        if ($post->published_at->isFuture()) {
            $job->delay($post->published_at);
        }
    }

    public function handle(): void
    {
        $post = Newsroom::query()->find($this->newsId);

        if (! $post || ! $post->notify || $post->notified_at || ! $post->published_at) {
            return;
        }

        if ($post->published_at->isFuture()) {
            self::dispatch((int) $post->id)->onQueue('low')->delay($post->published_at);

            return;
        }

        $actor = $this->actor($post);

        if (! $actor) {
            return;
        }

        $claimed = Newsroom::query()
            ->whereKey($post->id)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        if (! $claimed) {
            return;
        }

        User::query()
            ->whereNull('status')
            ->whereNotNull('profile_id')
            ->select(['id', 'profile_id'])
            ->chunkById(self::CHUNK, function ($users) use ($post, $actor) {
                $profiles = $users->pluck('profile_id')
                    ->map(fn ($id) => (int) $id)
                    ->reject(fn (int $id) => $id === $actor)
                    ->values()
                    ->all();

                if ($profiles !== []) {
                    NewsroomNotifyChunk::dispatch((int) $post->id, $actor, $profiles)->onQueue('low');
                }
            });
    }

    private function actor(Newsroom $post): ?int
    {
        if ($post->user_id) {
            $profile = User::query()->whereKey($post->user_id)->value('profile_id');
            if ($profile) {
                return (int) $profile;
            }
        }

        $admin = config_cache('instance.admin.pid');

        return is_numeric($admin) ? (int) $admin : null;
    }
}
