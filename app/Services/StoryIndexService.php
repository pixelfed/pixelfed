<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

class StoryIndexService
{
    public const STORY_TTL = 86400;

    private const int REBUILD_LOCK_TTL = 300;

    private const int REPAIR_THROTTLE = 60;

    private function authorKey($authorId)
    {
        return "story:by_author:{$authorId}";
    }

    private function storyKey($storyId)
    {
        return "story:{$storyId}";
    }

    private function seenKey($viewer, $author)
    {
        return "story:seen:{$viewer}:{$author}";
    }

    private function rebuildLockKey()
    {
        return 'story:rebuilding';
    }

    /**
     * Safely convert Redis result to integer, handling both predis and phpredis
     */
    private function redisToInt($value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) || is_numeric($value)) {
            return (int) $value;
        }

        // Handle phpredis object returns
        if (is_object($value) && method_exists($value, '__toString')) {
            return (int) $value->__toString();
        }

        // Fallback for unexpected types
        return 0;
    }

    /**
     * Safely convert Redis result to boolean
     */
    private function redisToBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value > 0;
        }

        if (is_string($value)) {
            return $value === '1' || strtolower($value) === 'true';
        }

        // Handle phpredis object returns
        if (is_object($value) && method_exists($value, '__toString')) {
            $str = $value->__toString();

            return $str === '1' || strtolower($str) === 'true';
        }

        return false;
    }

    /**
     * Safely execute Redis commands that return integers
     */
    private function redisInt(callable $command): int
    {
        return $this->redisToInt($command());
    }

    /**
     * Safely execute Redis commands that return booleans
     */
    private function redisBool(callable $command): bool
    {
        return $this->redisToBool($command());
    }

    /**
     * Safely convert Redis result to array, handling both predis and phpredis
     */
    private function redisToArray($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_null($value)) {
            return [];
        }

        // Handle phpredis object returns that might be iterable
        if (is_object($value)) {
            if (method_exists($value, 'toArray')) {
                return $value->toArray();
            }

            if ($value instanceof \Iterator || $value instanceof \IteratorAggregate) {
                return iterator_to_array($value);
            }

            if (method_exists($value, '__toString')) {
                $str = $value->__toString();

                return $str ? [$str] : [];
            }
        }

        // Handle single values
        if (is_string($value) || is_numeric($value)) {
            return [$value];
        }

        return [];
    }

    /**
     * Safely execute Redis commands that return arrays
     */
    private function redisArray(callable $command): array
    {
        return $this->redisToArray($command());
    }

    public function indexStory($story): void
    {
        if (! $story->active) {
            $this->removeStory($story->id, $story->profile_id);

            return;
        }

        $author = (string) $story->profile_id;
        $sid = (string) $story->id;
        $createdAt = $story->created_at;
        $score = $createdAt->getTimestamp();
        $expiresAt = $story->expires_at;
        $ttl = (int) max(0, $expiresAt->getTimestamp() - time());

        if ($ttl <= 0) {
            $this->removeStory($sid, $author);

            return;
        }

        $score = (float) $createdAt->getTimestamp();
        $duration = (int) ($story->duration ?? 0);
        $overlays = $story->story ? json_encode(data_get($story->story, 'overlays', [])) : '[]';
        $viewCount = (int) ($story->view_count ?? 0);
        $createdIso = $createdAt->toIso8601String();
        $type = $story->type;
        $path = $story->path;
        $canReply = $story->can_reply ? '1' : '0';
        $post = is_array($story->story) && is_array($story->story['post'] ?? null) ? json_encode($story->story['post']) : '';
        $poll = StoryPollService::stored($story->story);
        $poll = $poll ? json_encode($poll) : '';

        // The author key must live as long as the LONGEST-lived active story,
        // not whichever story is indexed last. rebuildIndex() reindexes an
        // author's stories newest-first, so the oldest (shortest-lived) story
        // is indexed last; a plain expire() would shorten the key's TTL and
        // drop the author from the index while newer stories are still live.
        // Read the current TTL up front (outside the pipeline) and only ever
        // extend, mirroring markSeen().
        $authorKeyTtl = (int) ($ttl + 3600);
        $currentAuthorTtl = $this->redisInt(fn () => Redis::ttl($this->authorKey($author)));
        if ($currentAuthorTtl > $authorKeyTtl) {
            $authorKeyTtl = $currentAuthorTtl;
        }

        Redis::pipeline(function ($pipe) use (
            $author,
            $sid,
            $score,
            $ttl,
            $authorKeyTtl,
            $duration,
            $overlays,
            $viewCount,
            $createdIso,
            $type,
            $path,
            $canReply,
            $post,
            $poll
        ) {
            $keyStory = $this->storyKey($sid);
            $keyAuth = $this->authorKey($author);

            $pipe->hset($keyStory, 'id', $sid);
            $pipe->hset($keyStory, 'profile_id', (string) $author);
            $pipe->hset($keyStory, 'type', (string) $type);
            $pipe->hset($keyStory, 'path', (string) $path);
            $pipe->hset($keyStory, 'duration', (string) $duration);
            $pipe->hset($keyStory, 'overlays', $overlays);
            $pipe->hset($keyStory, 'created_at', $createdIso);
            $pipe->hset($keyStory, 'view_count', (string) $viewCount);
            $pipe->hset($keyStory, 'can_reply', $canReply);
            $pipe->hset($keyStory, 'post', $post);
            $pipe->hset($keyStory, 'poll', $poll);
            $pipe->expire($keyStory, (int) $ttl);

            if (config('database.redis.client') === 'predis') {
                $pipe->zadd($keyAuth, [$sid => $score]);
            } else {
                $pipe->zadd($keyAuth, $score, $sid);
            }
            $pipe->sadd('story:active_authors', $author);
            $pipe->expire($keyAuth, $authorKeyTtl);
        });
    }

    public function removeStory(string|int $storyId, string|int $authorId): void
    {
        $sid = (string) $storyId;
        $aid = (string) $authorId;

        Redis::pipeline(function ($pipe) use ($sid, $aid) {
            $pipe->zrem($this->authorKey($aid), $sid);
            $pipe->del($this->storyKey($sid));
        });

        if ($this->redisInt(fn () => Redis::zcard($this->authorKey($aid))) === 0) {
            Redis::srem('story:active_authors', $aid);
        }
    }

    public function markSeen(int $viewerId, int $authorId, int $storyId, \DateTimeInterface $storyCreatedAt): void
    {
        $key = $this->seenKey($viewerId, $authorId);
        Redis::sadd($key, (string) $storyId);

        $expiresAt = now()->parse($storyCreatedAt)->addSeconds(self::STORY_TTL);
        $secondsUntilExpiry = $expiresAt->getTimestamp() - time();
        $ttl = max(1, $secondsUntilExpiry);

        $currentTtl = $this->redisInt(fn () => Redis::ttl($key));
        if ($currentTtl < 0) {
            $currentTtl = 0;
        }

        $finalTtl = max($ttl, $currentTtl);

        Redis::expire($key, $finalTtl);
    }

    public function incrementViewCount(string|int $storyId, int $by = 1): void
    {
        $key = $this->storyKey($storyId);

        if (! $this->redisBool(fn () => Redis::exists($key))) {
            return;
        }

        Redis::hincrby($key, 'view_count', $by);

        if (! $this->redisBool(fn () => Redis::hexists($key, 'id'))) {
            Redis::del($key);
        }
    }

    /**
     * Keep the cached following set in sync when a follow is created.
     * Only touches the key if it already exists; otherwise the next carousel
     * fetch hydrates from SQL and picks up the new follow anyway.
     */
    public function addFollowing(int $followerId, int $followingId): void
    {
        $key = "following:{$followerId}";

        if (! Redis::exists($key)) {
            return;
        }

        Redis::sadd($key, (string) $followingId);
    }

    /**
     * Keep the cached following set in sync when a follow is removed.
     */
    public function removeFollowing(int $followerId, int $followingId): void
    {
        $key = "following:{$followerId}";

        if (! Redis::exists($key)) {
            return;
        }

        Redis::srem($key, (string) $followingId);
    }

    public function rebuildIndex(): array
    {
        $lockKey = $this->rebuildLockKey();

        $lockAcquired = Redis::setnx($lockKey, '1');
        if ($lockAcquired) {
            Redis::expire($lockKey, self::REBUILD_LOCK_TTL);
        }

        if (! $lockAcquired) {
            return ['status' => 'already_rebuilding', 'message' => 'Index rebuild already in progress'];
        }

        try {
            $stats = ['indexed' => 0, 'expired' => 0, 'errors' => 0, 'seen_rebuilt' => 0, 'seen_errors' => 0];

            $this->clearStoryCache();

            DB::table('stories')
                ->where('active', true)
                ->where('expires_at', '>', now())
                ->orderBy('id')
                ->chunkById(500, function ($stories) use (&$stats) {
                    foreach ($stories as $story) {
                        try {
                            $this->indexStory($this->fromRow($story));
                            $stats['indexed']++;
                        } catch (\Throwable $e) {
                            $stats['errors']++;
                            if (config('app.dev_log')) {
                                Log::error('Failed to index story during rebuild', [
                                    'story_id' => $story->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                }, 'id');

            $cutoffDate = now()->subHours(48);

            DB::table('story_views')
                ->join('stories', 'story_views.story_id', '=', 'stories.id')
                ->where('story_views.created_at', '>=', $cutoffDate)
                ->where('stories.active', true)
                ->where('stories.expires_at', '>', now())
                ->select(
                    'story_views.id',
                    'story_views.profile_id as viewer_id',
                    'story_views.story_id',
                    'stories.profile_id as author_id',
                    'stories.created_at as story_created_at',
                    'story_views.created_at as view_created_at'
                )
                ->orderBy('story_views.id')
                ->chunkById(1000, function ($views) use (&$stats) {
                    foreach ($views as $view) {
                        try {
                            $this->markSeen(
                                (int) $view->viewer_id,
                                (int) $view->author_id,
                                (int) $view->story_id,
                                now()->parse($view->story_created_at)
                            );
                            $stats['seen_rebuilt']++;
                        } catch (\Throwable $e) {
                            $stats['seen_errors']++;
                            if (config('app.dev_log')) {
                                Log::error('Failed to rebuild seen data during cache rebuild', [
                                    'viewer_id' => $view->viewer_id,
                                    'story_id' => $view->story_id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                }, 'story_views.id', 'id');

            return [
                'status' => 'success',
                'message' => 'Story index and seen data rebuilt successfully',
                'stats' => $stats,
            ];
        } finally {
            Redis::del($lockKey);
        }
    }

    private function clearStoryCache(): void
    {
        $lockKey = $this->rebuildLockKey();
        $prefix = (string) config('database.redis.options.prefix');

        $storyKeys = $this->redisArray(fn () => Redis::keys('story:*'));
        $storyKeys = array_filter($storyKeys, function ($key) use ($lockKey) {
            // Never delete follower carousels or the rebuild mutex itself, or we
            // release the lock rebuildIndex() is holding.
            return ! str_contains($key, 'following:')
                && ! str_contains($key, $lockKey);
        });

        if (! empty($storyKeys)) {
            // Redis::keys() returns prefixed key names, but Redis::del() re-adds
            // the prefix. Strip it so del() targets the real keys instead of a
            // double-prefixed no-op.
            if ($prefix !== '') {
                $storyKeys = array_map(function ($key) use ($prefix) {
                    return str_starts_with($key, $prefix) ? substr($key, strlen($prefix)) : $key;
                }, $storyKeys);
            }

            $chunks = array_chunk($storyKeys, 1000);
            foreach ($chunks as $chunk) {
                Redis::del(...$chunk);
            }
        }
    }

    private function ensureStoryCacheHealth(): bool
    {
        $activeCount = $this->redisInt(fn () => Redis::scard('story:active_authors'));

        if ($activeCount > 0) {
            return true;
        }

        $dbActiveCount = DB::table('stories')
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->count();

        if ($dbActiveCount === 0) {
            return true;
        }

        if (config('app.dev_log')) {
            Log::info('Story cache appears empty, triggering rebuild', [
                'db_active_stories' => $dbActiveCount,
                'redis_active_authors' => $activeCount,
            ]);
        }

        $result = $this->rebuildIndex();

        return $result['status'] === 'success';
    }

    public function fetchCarouselNodes(int $viewerId, callable $profileHydrator): array
    {
        if (! $this->ensureStoryCacheHealth()) {
            if (config('app.dev_log')) {
                Log::warning('Failed to rebuild story cache, falling back to database query');
            }

            return $this->fetchCarouselNodesFromDatabase($viewerId, $profileHydrator);
        }

        $pid = (string) $viewerId;

        if (! Redis::exists("following:{$pid}")) {
            $this->hydrateFollowingFromSql($viewerId);
        }

        $followingCount = $this->redisInt(fn () => Redis::scard("following:{$pid}"));
        $activeCount = $this->redisInt(fn () => Redis::scard('story:active_authors'));

        $authorIds = [];

        if ($followingCount > 1500) {
            $active = $this->redisArray(fn () => Redis::smembers('story:active_authors'));
            if ($active) {
                $results = Redis::pipeline(function ($pipe) use ($active, $pid) {
                    foreach ($active as $aid) {
                        $pipe->sismember("following:{$pid}", $aid);
                    }
                });

                if (is_array($results) && count($results) === count($active)) {
                    foreach ($active as $i => $aid) {
                        if ($this->redisToBool($results[$i] ?? false)) {
                            $authorIds[] = $aid;
                        }
                    }
                } else {
                    $authorIds = array_filter($active, fn ($aid): bool => $this->redisBool(fn () => Redis::sismember("following:{$pid}", $aid)));
                }
            }
        } else {
            $authorIds = $this->redisArray(fn () => Redis::sinter("following:{$pid}", 'story:active_authors'));
        }

        if (
            $this->redisInt(fn () => Redis::zcard($this->authorKey($pid))) > 0
            || $this->redisBool(fn () => Redis::sismember('story:active_authors', $pid))
        ) {
            array_unshift($authorIds, $pid);
            $authorIds = array_values(array_unique($authorIds));
        }

        if (empty($authorIds)) {
            return [];
        }

        [$authorToStoryIds, $authorLatestTs, $storyMap, $storyScores] = $this->readAuthors($authorIds);

        $broken = $this->brokenAuthors($authorToStoryIds, $storyMap, $storyScores);

        if ($broken !== [] && $this->repairAuthors($broken) > 0) {
            [$authorToStoryIds, $authorLatestTs, $storyMap] = $this->readAuthors($authorIds);
        }

        $seenCache = [];
        foreach ($authorIds as $aid) {
            $seenCache[$aid] = $this->redisArray(fn () => Redis::smembers($this->seenKey($viewerId, (int) $aid)));
            $seenCache[$aid] = array_flip($seenCache[$aid]);
        }

        // Ensure $authorIds is always an array before using array_map
        $authorIds = $this->redisToArray($authorIds);
        $profiles = $profileHydrator(array_map('intval', $authorIds));

        $nodes = [];
        foreach ($authorIds as $aid) {
            $profile = $profiles[(int) $aid] ?? null;
            if (! $profile) {
                continue;
            }

            $isAuthor = ((string) $profile['id'] === $pid);
            $storyItems = [];
            foreach (Arr::get($authorToStoryIds, $aid, []) as $sid) {
                $h = $storyMap[$sid] ?? null;
                if (! $h) {
                    continue;
                }

                $durationMs = max(((int) $h['duration']) * 1000, 10000);
                $viewed = $isAuthor ? true : isset($seenCache[$aid][$sid]);

                $storyItems[] = [
                    'id' => (string) $sid,
                    'type' => $h['type'],
                    'url' => url(Storage::url($h['path'])),
                    'overlays' => json_decode($h['overlays'] ?? '[]', true) ?: [],
                    'duration' => $durationMs,
                    'viewed' => $viewed,
                    'can_reply' => ! $isAuthor && ($h['can_reply'] ?? '1') !== '0' && StoryService::repliesEnabled(),
                    'post' => StoryShareService::carouselPost(json_decode($h['post'] ?? '', true)),
                    'poll' => StoryPollService::forViewer(
                        StoryPollService::stored(['poll' => json_decode($h['poll'] ?? '', true)]),
                        (int) $sid,
                        (int) $pid,
                        $isAuthor,
                    ),
                    'created_at' => $h['created_at'],
                    ...($isAuthor ? ['view_count' => (int) ($h['view_count'] ?? 0)] : []),
                ];
            }

            if (empty($storyItems)) {
                continue;
            }

            $url = ! empty($profile['local'])
                ? url("/stories/{$profile['username']}")
                : url("/i/rs/{$profile['id']}");

            $nodes[] = [
                'id' => $isAuthor ? 'self:'.$profile['id'] : 'pfs:'.$profile['id'],
                'username' => $profile['username'],
                'username_acct' => $profile['acct'],
                'profile_id' => (string) $profile['id'],
                'avatar' => $profile['avatar'],
                'is_author' => $isAuthor,
                'stories' => collect($storyItems)->sortBy('id')->values()->all(),
                'url' => $url,
                'hasViewed' => collect($storyItems)->every(fn ($s): bool => $s['viewed'] === true),
                '_latest_ts' => $authorLatestTs[$aid] ?? 0,
            ];
        }

        usort($nodes, function ($a, $b) {
            if ($a['is_author'] && ! $b['is_author']) {
                return -1;
            }
            if (! $a['is_author'] && $b['is_author']) {
                return 1;
            }
            if ($a['hasViewed'] !== $b['hasViewed']) {
                return $a['hasViewed'] <=> $b['hasViewed'];
            }

            return ($b['_latest_ts'] ?? 0) <=> ($a['_latest_ts'] ?? 0);
        });

        foreach ($nodes as &$n) {
            unset($n['_latest_ts']);
        }

        return $nodes;
    }

    private function fetchCarouselNodesFromDatabase(int $viewerId, callable $profileHydrator): array
    {
        $following = DB::table('followers')
            ->where('profile_id', $viewerId)
            ->pluck('following_id')
            ->map(fn ($id): string => (string) $id)
            ->toArray();

        $authorIds = array_merge([(string) $viewerId], $following);

        $stories = DB::table('stories')
            ->whereIn('profile_id', array_map('intval', $authorIds))
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->orderBy('profile_id')
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy('profile_id');

        if ($stories->isEmpty()) {
            return [];
        }

        $profiles = $profileHydrator(array_map('intval', $stories->keys()->toArray()));

        $nodes = [];
        foreach ($stories as $profileId => $profileStories) {
            $profile = $profiles[(int) $profileId] ?? null;
            if (! $profile) {
                continue;
            }

            $isAuthor = ((int) $profile['id'] === $viewerId);
            $storyItems = [];

            foreach ($profileStories as $story) {
                $durationMs = max(((int) $story->duration) * 1000, 10000);

                $storyItems[] = [
                    'id' => (string) $story->id,
                    'type' => $story->type,
                    'url' => url(Storage::url($story->path)),
                    'overlays' => json_decode($story->story ?? '{}', true)['overlays'] ?? [],
                    'duration' => $durationMs,
                    'viewed' => false,
                    'can_reply' => ! $isAuthor && (bool) $story->can_reply && StoryService::repliesEnabled(),
                    'post' => StoryShareService::carouselPost(json_decode($story->story ?? '{}', true)['post'] ?? null),
                    'poll' => StoryPollService::forViewer(
                        StoryPollService::stored(json_decode($story->story ?? '{}', true)),
                        (int) $story->id,
                        $viewerId,
                        $isAuthor,
                    ),
                    'created_at' => $story->created_at,
                    ...($isAuthor ? ['view_count' => (int) ($story->view_count ?? 0)] : []),
                ];
            }

            if (empty($storyItems)) {
                continue;
            }

            $url = ! empty($profile['local'])
                ? url("/stories/{$profile['username']}")
                : url("/i/rs/{$profile['id']}");

            $nodes[] = [
                'id' => $isAuthor ? 'self:'.$profile['id'] : 'pfs:'.$profile['id'],
                'username' => $profile['username'],
                'username_acct' => $profile['acct'],
                'profile_id' => (string) $profile['id'],
                'avatar' => $profile['avatar'],
                'is_author' => $isAuthor,
                'stories' => collect($storyItems)->sortBy('id')->values()->all(),
                'url' => $url,
                'hasViewed' => false,
                '_latest_ts' => Carbon::parse($profileStories->first()->created_at)->timestamp,
            ];
        }

        usort($nodes, function ($a, $b) {
            if ($a['is_author'] && ! $b['is_author']) {
                return -1;
            }
            if (! $a['is_author'] && $b['is_author']) {
                return 1;
            }

            return ($b['_latest_ts'] ?? 0) <=> ($a['_latest_ts'] ?? 0);
        });

        foreach ($nodes as &$n) {
            unset($n['_latest_ts']);
        }

        return $nodes;
    }

    public function repairAuthors(array $profileIds, bool $throttle = true): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $profileIds))));

        if ($throttle) {
            $ids = array_values(array_filter($ids, fn (int $id): bool => $this->claimRepair($id)));
        }

        $indexed = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $live = [];

            $rows = DB::table('stories')
                ->whereIn('profile_id', $chunk)
                ->where('active', true)
                ->where('expires_at', '>', now())
                ->get();

            foreach ($rows as $row) {
                try {
                    $this->indexStory($this->fromRow($row));
                    $live[(int) $row->profile_id][] = (string) $row->id;
                    $indexed++;
                } catch (\Throwable $e) {
                    Log::warning('StoryIndexService: could not repair story '.$row->id.': '.$e->getMessage());
                }
            }

            $this->prune($chunk, $live);
        }

        return $indexed;
    }

    public function reconcile(): array
    {
        $stats = ['checked' => 0, 'authors' => 0, 'indexed' => 0, 'cleared' => 0];
        $broken = [];
        $liveAuthors = [];

        DB::table('stories')
            ->select('id', 'profile_id', 'can_reply')
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$stats, &$broken, &$liveAuthors) {
                $rows = $rows->values();

                $results = $this->redisArray(fn () => Redis::pipeline(function ($pipe) use ($rows) {
                    foreach ($rows as $row) {
                        $pipe->hget($this->storyKey($row->id), 'can_reply');
                        $pipe->zscore($this->authorKey($row->profile_id), (string) $row->id);
                        $pipe->sismember('story:active_authors', (string) $row->profile_id);
                    }
                }));

                foreach ($rows as $i => $row) {
                    $stats['checked']++;
                    $author = (int) $row->profile_id;
                    $liveAuthors[$author] = true;

                    $reply = $results[$i * 3] ?? null;
                    $score = $results[$i * 3 + 1] ?? null;
                    $member = $this->redisToBool($results[$i * 3 + 2] ?? false);
                    $expected = $row->can_reply ? '1' : '0';

                    if (! is_string($reply) || $reply !== $expected || $score === null || $score === false || ! $member) {
                        $broken[$author] = true;
                    }
                }
            });

        $stats['authors'] = count($broken);
        $stats['indexed'] = $this->repairAuthors(array_keys($broken), false);

        $listed = array_map('intval', $this->redisArray(fn () => Redis::smembers('story:active_authors')));
        $stale = array_values(array_filter($listed, fn (int $id): bool => $id > 0 && ! isset($liveAuthors[$id])));

        if ($stale !== []) {
            $this->repairAuthors($stale, false);
            $stats['cleared'] = count($stale);
        }

        return $stats;
    }

    private function heal(int $profileId): void
    {
        $state = $this->redisArray(fn () => Redis::pipeline(function ($pipe) use ($profileId) {
            $pipe->exists($this->authorKey($profileId));
            $pipe->sismember('story:active_authors', (string) $profileId);
        }));

        if (! $this->redisToBool($state[0] ?? false) && $this->redisToBool($state[1] ?? false)) {
            $this->repairAuthors([$profileId]);
        }
    }

    private function claimRepair(int $profileId): bool
    {
        $key = "story:repair:{$profileId}";

        if (! $this->redisBool(fn () => Redis::setnx($key, '1'))) {
            return false;
        }

        Redis::expire($key, self::REPAIR_THROTTLE);

        return true;
    }

    private function prune(array $profileIds, array $live): void
    {
        foreach ($profileIds as $id) {
            if (! isset($live[$id])) {
                Redis::del($this->authorKey($id));
                Redis::srem('story:active_authors', (string) $id);

                continue;
            }

            $indexed = array_map('strval', $this->redisArray(fn () => Redis::zrange($this->authorKey($id), 0, -1)));
            $stale = array_values(array_diff($indexed, $live[$id]));

            if ($stale !== []) {
                Redis::zrem($this->authorKey($id), ...$stale);
            }
        }
    }

    private function readAuthors(array $authorIds): array
    {
        $authorIds = array_values($authorIds);
        $opt = $this->withScoresOpt();

        $responses = $this->redisArray(fn () => Redis::pipeline(function ($pipe) use ($authorIds, $opt) {
            foreach ($authorIds as $aid) {
                $pipe->zrevrange($this->authorKey($aid), 0, -1, $opt);
            }
        }));

        $authorToStoryIds = [];
        $authorLatestTs = [];
        $storyScores = [];

        foreach ($authorIds as $i => $aid) {
            $withScores = $this->redisToArray($responses[$i] ?? []);
            $authorToStoryIds[$aid] = array_keys($withScores);
            $authorLatestTs[$aid] = $withScores ? (float) array_values($withScores)[0] : 0.0;

            foreach ($withScores as $sid => $score) {
                $storyScores[$sid] = (float) $score;
            }
        }

        $storyMap = [];

        foreach (array_keys($storyScores) as $sid) {
            $h = $this->redisArray(fn () => Redis::hgetall($this->storyKey($sid)));

            if (! empty($h)) {
                $storyMap[$sid] = $h;
            }
        }

        return [$authorToStoryIds, $authorLatestTs, $storyMap, $storyScores];
    }

    private function brokenAuthors(array $authorToStoryIds, array $storyMap, array $storyScores): array
    {
        $cutoff = time() - self::STORY_TTL;
        $broken = [];

        foreach ($authorToStoryIds as $aid => $ids) {
            if ($ids === []) {
                $broken[] = (int) $aid;

                continue;
            }

            foreach ($ids as $sid) {
                if (! isset($storyMap[$sid]) && ($storyScores[$sid] ?? 0) > $cutoff) {
                    $broken[] = (int) $aid;

                    break;
                }
            }
        }

        return $broken;
    }

    private function fromRow(object $row): object
    {
        $story = $row->story ?? null;

        if (is_string($story)) {
            $story = json_decode($story, true);
        }

        return (object) [
            'id' => $row->id,
            'profile_id' => $row->profile_id,
            'active' => $row->active,
            'created_at' => Carbon::parse($row->created_at),
            'expires_at' => Carbon::parse($row->expires_at),
            'duration' => $row->duration ?? 0,
            'story' => is_array($story) ? $story : null,
            'view_count' => $row->view_count ?? 0,
            'type' => $row->type,
            'path' => $row->path,
            'can_reply' => (bool) ($row->can_reply ?? true),
        ];
    }

    private function hydrateFollowingFromSql(int $viewerId): void
    {
        $followingKey = "following:{$viewerId}";
        $hasResults = false;

        DB::table('followers')
            ->where('profile_id', $viewerId)
            ->orderBy('id')
            ->chunk(1000, function ($followers) use ($followingKey, &$hasResults) {
                $hasResults = true;
                $ids = $followers->map(fn ($f): string => (string) $f->following_id)->all();
                if (! empty($ids)) {
                    Redis::sadd($followingKey, ...$ids);
                }
            });

        if (! $hasResults) {
            Redis::pipeline(function ($pipe) use ($followingKey) {
                $pipe->sadd($followingKey, '__empty__');
                $pipe->expire($followingKey, 3600);
            });
        } else {
            Redis::expire($followingKey, 43200);
        }
    }

    private function withScoresOpt()
    {
        return config('database.redis.client') === 'predis' ? ['withscores' => true] : true;
    }

    public function hasActiveStory(int $profileId): bool
    {
        return $this->activeStoryCount($profileId) > 0;
    }

    public function activeStoryCount(int $profileId): int
    {
        $this->heal($profileId);

        $min = '('.(time() - self::STORY_TTL);

        return $this->redisInt(fn () => Redis::zcount($this->authorKey($profileId), $min, '+inf'));
    }

    /**
     * @return list<string>
     */
    public function activeStoryIds(int $profileId): array
    {
        $this->heal($profileId);

        $min = '('.(time() - self::STORY_TTL);

        return array_values(array_map('strval', $this->redisArray(fn () => Redis::zrangebyscore($this->authorKey($profileId), $min, '+inf'))));
    }

    /**
     * Newest live story id for an author, or null. Same window as above.
     */
    public function latestStoryId(int $profileId): ?int
    {
        $this->heal($profileId);

        $min = '('.(time() - self::STORY_TTL);

        $ids = $this->redisArray(fn () => Redis::zrevrangebyscore(
            $this->authorKey($profileId),
            '+inf',
            $min,
            ['limit' => [0, 1]]
        ));

        return $ids ? (int) $ids[0] : null;
    }

    /**
     * Story ids the viewer has seen from this author. Empty if nothing is
     * recorded (or the seen key already expired with the stories).
     */
    public function seenStoryIds(int $viewerId, int $authorId): array
    {
        return $this->redisArray(fn () => Redis::smembers($this->seenKey($viewerId, $authorId)));
    }

    /**
     * True when the index positively knows the viewer saw this story.
     * False means "not recorded here", not "definitely unseen".
     */
    public function hasSeen(int $viewerId, int $storyId): bool
    {
        $authorId = Redis::hget($this->storyKey($storyId), 'profile_id');

        if (! $authorId) {
            return false;
        }

        return $this->redisBool(fn () => Redis::sismember(
            $this->seenKey($viewerId, (int) $authorId),
            (string) $storyId
        ));
    }
}
