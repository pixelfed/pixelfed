<?php

namespace App\Services;

use App\Jobs\StoryPipeline\StoryAdminRemove;
use App\Models\Profile;
use App\Models\Story;
use App\Models\StoryView;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;
use Throwable;

class StoryService
{
    const STORY_KEY = 'pf:services:stories:v1:';

    public const VIDEO_LIMITS = [15, 30, 60];

    public const REMOVAL_KEY = 'pf:admin:stories:removing:';

    public const REMOVAL_UNDO_SECONDS = 10;

    public static function removeByStaff(Story $story): bool
    {
        $key = self::REMOVAL_KEY.$story->id;

        if (Cache::has($key)) {
            return false;
        }

        $token = Str::random(24);
        Cache::put($key, $token, now()->addMinutes(30));

        $story->active = false;
        $story->save();

        app(StoryIndexService::class)->removeStory($story->id, $story->profile_id);
        self::delLatest($story->profile_id);
        self::delById($story->id);

        StoryAdminRemove::dispatch((int) $story->id, $token)
            ->delay(now()->addSeconds(self::REMOVAL_UNDO_SECONDS))
            ->onQueue('story');

        return true;
    }

    public static function maxPerDay(): int
    {
        $value = (int) config_cache('instance.stories.max_per_day');

        return $value > 0 ? min($value, 100) : Story::MAX_PER_DAY;
    }

    public static function maxVideoSeconds(): int
    {
        $value = (int) config_cache('instance.stories.max_video_seconds');

        return $value > 0 ? min($value, 60) : 60;
    }

    public static function federationEnabled(): bool
    {
        return (bool) config_cache('instance.stories.federation');
    }

    public static function repliesEnabled(): bool
    {
        return (bool) config_cache('instance.stories.replies');
    }

    /**
     * Followers an account needs before it can add a link sticker.
     */
    public static function linkMinFollowers(): int
    {
        return max(0, (int) config('instance.stories.link_min_followers', 1000));
    }

    public static function canAddLinks(Profile $profile): bool
    {
        return (int) $profile->followers_count >= self::linkMinFollowers();
    }

    public static function reachedDailyLimit(int $profileId): bool
    {
        return Story::whereProfileId($profileId)
            ->whereActive(true)
            ->where('expires_at', '>', now())
            ->count() >= self::maxPerDay();
    }

    public static function videoSeconds(UploadedFile $file): ?float
    {
        try {
            $duration = FFMpeg::open($file)->probe()->duration();
        } catch (Throwable) {
            return null;
        }

        return is_numeric($duration) ? (float) $duration : null;
    }

    public static function videoTooLong(UploadedFile $file): bool
    {
        $seconds = self::videoSeconds($file);

        return $seconds !== null && $seconds > self::maxVideoSeconds() + 0.5;
    }

    public static function get($id)
    {
        $account = AccountService::get($id);
        if (! $account) {
            return false;
        }

        $res = [
            'profile' => [
                'id' => (string) $account['id'],
                'avatar' => $account['avatar'],
                'username' => $account['username'],
                'url' => $account['url'],
            ],
        ];

        $res['stories'] = self::getStories($id);

        return $res;
    }

    public static function getById($id)
    {
        return Story::find($id);
    }

    public static function delById($id)
    {
        return Cache::forget(self::STORY_KEY.'by-id:id-'.$id);
    }

    public static function getStories($id, $pid = null)
    {
        $stories = Story::whereProfileId($id)
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->latest()
            ->get();

        if ($stories->isEmpty()) {
            return [];
        }

        $seen = $pid
            ? self::seenLookup((int) $pid, (int) $id, $stories->pluck('id')->all())
            : [];

        return $stories
            ->map(function ($s) use ($seen) {
                return [
                    'id' => (string) $s->id,
                    'type' => $s->type,
                    'duration' => 10,
                    'seen' => isset($seen[$s->id]),
                    'created_at' => $s->created_at->toAtomString(),
                    'expires_at' => $s->expires_at->toAtomString(),
                    'media' => url(Storage::url($s->path)),
                    'can_reply' => (bool) $s->can_reply && self::repliesEnabled(),
                    'can_react' => (bool) $s->can_react,
                    'poll' => null,
                ];
            })
            ->toArray();
    }

    private static function seenLookup(int $viewerId, int $authorId, array $storyIds): array
    {
        $seen = app(StoryIndexService::class)->seenStoryIds($viewerId, $authorId);

        if (empty($seen)) {
            $seen = StoryView::whereProfileId($viewerId)
                ->whereIn('story_id', $storyIds)
                ->pluck('story_id')
                ->all();
        }

        return array_flip($seen);
    }

    public static function views($id)
    {
        return StoryView::whereStoryId($id)
            ->pluck('profile_id')
            ->toArray();
    }

    public static function hasSeen($pid, $sid)
    {
        if (app(StoryIndexService::class)->hasSeen((int) $pid, (int) $sid)) {
            return true;
        }

        $key = self::STORY_KEY.'seen:'.$pid.':'.$sid;

        return Cache::remember($key, 3600, function () use ($pid, $sid) {
            return StoryView::whereStoryId($sid)
                ->whereProfileId($pid)
                ->exists();
        });
    }

    public static function latest($pid)
    {
        $id = app(StoryIndexService::class)->latestStoryId((int) $pid);
        if ($id) {
            return $id;
        }

        return Cache::remember(self::STORY_KEY.'latest:pid-'.$pid, 3600, function () use ($pid) {
            $story = Story::whereProfileId($pid)
                ->where('active', true)
                ->where('expires_at', '>', now())
                ->latest()
                ->first();

            return $story ? $story->id : null;
        });
    }

    public static function delLatest($pid)
    {
        Cache::forget(self::STORY_KEY.'latest:pid-'.$pid);
        AccountService::del($pid);

        return Cache::forget('pf:stories:recent-self:'.$pid);
    }

    public static function addSeen($pid, $sid)
    {
        return Cache::put(self::STORY_KEY.'seen:'.$pid.':'.$sid, true, 86400);
    }

    public static function adminStats()
    {
        return Cache::remember('pf:admin:stories:stats', 300, function () {
            $total = Story::count();

            return [
                'active' => [
                    'today' => Story::whereDate('created_at', now()->today())->count(),
                    'month' => Story::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
                ],
                'total' => $total,
                'remote' => [
                    'today' => Story::whereLocal(false)->whereDate('created_at', now()->today())->count(),
                    'month' => Story::whereLocal(false)->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
                ],
                'storage' => [
                    'sum' => (int) Story::sum('size'),
                    'average' => (int) Story::avg('size'),
                ],
                'avg_spu' => $total ? (int) ($total / Story::distinct()->count('profile_id')) : 'N/A',
                'avg_duration' => (int) floor(Story::avg('duration')),
                'avg_type' => $total ? Story::selectRaw('type, count(id) as count')->groupBy('type')->orderByDesc('count')->first()->type : 'N/A',
            ];
        });
    }

    public static function rotateQueue()
    {
        return Redis::smembers('pf:stories:rotate-queue');
    }

    public static function addRotateQueue($id)
    {
        return Redis::sadd('pf:stories:rotate-queue', $id);
    }

    public static function removeRotateQueue($id)
    {
        self::delById($id);

        return Redis::srem('pf:stories:rotate-queue', $id);
    }

    public static function reactIncrement($storyId, $profileId): int
    {
        $key = 'pf:stories:react-counter:storyid-'.$storyId.':profileid-'.$profileId;

        $count = (int) Redis::incr($key);
        if ($count === 1) {
            Redis::expire($key, 86400);
        }

        return $count;
    }

    public static function reactCounter($storyId, $profileId): int
    {
        $key = 'pf:stories:react-counter:storyid-'.$storyId.':profileid-'.$profileId;

        return (int) (Redis::get($key) ?? 0);
    }
}
