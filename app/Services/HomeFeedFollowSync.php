<?php

namespace App\Services;

use App\Jobs\HomeFeedPipeline\FeedFollowPipeline;
use Throwable;

class HomeFeedFollowSync
{
    /**
     * @var array<int, array{follow: array<int, int>, unfollow: array<int, int>}>
     */
    private static array $pending = [];

    private static ?int $armedFor = null;

    public static function followed(int $actorId, int $targetId): void
    {
        self::queue($actorId, $targetId, 'follow');
    }

    public static function unfollowed(int $actorId, int $targetId): void
    {
        self::queue($actorId, $targetId, 'unfollow');
    }

    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];
        self::$armedFor = null;

        foreach ($pending as $actorId => $changes) {
            try {
                if ($changes['unfollow']) {
                    self::removeAuthors($actorId, $changes['unfollow']);
                }

                foreach ($changes['follow'] as $targetId) {
                    (new FeedFollowPipeline($actorId, $targetId))->handle();
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private static function queue(int $actorId, int $targetId, string $kind): void
    {
        $other = $kind === 'follow' ? 'unfollow' : 'follow';
        self::$pending[$actorId] ??= ['follow' => [], 'unfollow' => []];
        unset(self::$pending[$actorId][$other][$targetId]);
        self::$pending[$actorId][$kind][$targetId] = $targetId;

        if (app()->runningInConsole()) {
            self::flush();

            return;
        }

        if (self::$armedFor !== spl_object_id(app())) {
            self::$armedFor = spl_object_id(app());
            app()->terminating(fn () => self::flush());
        }
    }

    /**
     * @param  array<int, int>  $authorIds
     */
    private static function removeAuthors(int $actorId, array $authorIds): void
    {
        if (! HomeTimelineService::cacheKeyExists($actorId)) {
            return;
        }

        $authors = array_flip(array_map('strval', $authorIds));

        foreach (HomeTimelineService::get($actorId, 0, -1) as $id) {
            $status = StatusService::get($id, false);
            $author = $status['account']['id'] ?? null;

            if ($author !== null && isset($authors[(string) $author])) {
                HomeTimelineService::rem($actorId, $id);
            }
        }
    }
}
