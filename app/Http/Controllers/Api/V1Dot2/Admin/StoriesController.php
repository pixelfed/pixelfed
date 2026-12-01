<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\StoryPipeline\StoryAdminRemove;
use App\Models\Story;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\StoryIndexService;
use App\Services\StoryService;
use App\Util\Site\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class StoriesController extends AdminApiController
{
    public const FILTERS = ['all', 'local', 'remote'];

    public const UNDO_SECONDS = 10;

    private const PER_PAGE = 48;

    private const STATS_KEY = 'pf:admin:stories:stats:v2';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'stories');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);

        $stories = $this->live()
            ->when($filter === 'local', fn ($q) => $q->where('local', true))
            ->when($filter === 'remote', fn ($q) => $q->where('local', false))
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $stories->count() > self::PER_PAGE;
        $stories = $stories->take(self::PER_PAGE);
        $profileIds = $stories->pluck('profile_id')->unique()->all();
        $positions = $this->positions($profileIds);
        $users = $this->users($profileIds);

        return $this->json([
            'data' => $stories->map(fn (Story $story) => $this->present($story, $positions, $users))->filter()->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'settings' => $this->settings(),
        ]);
    }

    public function remove(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'stories', true);
        $story = Story::query()->findOrFail((int) $id);
        $key = StoryService::REMOVAL_KEY.$story->id;

        if (! Cache::has($key)) {
            $token = Str::random(24);
            Cache::put($key, $token, now()->addMinutes(30));

            $story->active = false;
            $story->save();

            app(StoryIndexService::class)->removeStory($story->id, $story->profile_id);
            StoryService::delLatest($story->profile_id);
            StoryService::delById($story->id);

            StoryAdminRemove::dispatch((int) $story->id, $token)
                ->delay(now()->addSeconds(self::UNDO_SECONDS))
                ->onQueue('story');

            $this->audit($actor, 'story.remove', 'story', (int) $story->id, [
                'account' => AccountService::get($story->profile_id, true)['acct'] ?? null,
                'local' => (bool) $story->local,
            ]);
        }

        return $this->json(['id' => (string) $story->id, 'undo_seconds' => self::UNDO_SECONDS]);
    }

    public function restore(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'stories', true);
        $token = Cache::pull(StoryService::REMOVAL_KEY.(int) $id);
        $story = $token ? Story::query()->find((int) $id) : null;

        if (! $story) {
            return $this->json(['message' => 'Too late to undo. The story was already deleted.'], 410);
        }

        $story->active = true;
        $story->save();

        if ($story->expires_at && $story->expires_at->isFuture()) {
            app(StoryIndexService::class)->indexStory($story);
        }

        StoryService::delLatest($story->profile_id);
        $this->audit($actor, 'story.restore', 'story', (int) $story->id);

        return $this->json($this->present($story, $this->positions([$story->profile_id]), $this->users([$story->profile_id])));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'stories', true);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'federation' => 'required|boolean',
            'replies' => 'required|boolean',
            'max_video_seconds' => ['required', 'integer', Rule::in(StoryService::VIDEO_LIMITS)],
            'max_per_day' => 'required|integer|min:1|max:100',
        ]);

        $before = $this->settings();
        $map = [
            'enabled' => 'instance.stories.enabled',
            'federation' => 'instance.stories.federation',
            'replies' => 'instance.stories.replies',
            'max_video_seconds' => 'instance.stories.max_video_seconds',
            'max_per_day' => 'instance.stories.max_per_day',
        ];

        foreach ($map as $field => $key) {
            ConfigCacheService::put($key, is_bool($data[$field]) ? (bool) $data[$field] : (int) $data[$field]);
        }

        if ($before['federation'] && ! $data['federation']) {
            Story::query()->where('local', false)->where('active', true)->update(['active' => false]);
        }

        Cache::forget(Config::CACHE_KEY);
        Cache::forget(self::STATS_KEY);

        $after = $this->settings();
        $this->audit($actor, 'settings.stories', null, null, ['from' => $before, 'to' => $after]);

        return $this->json($after);
    }

    protected function live()
    {
        return Story::query()
            ->where('active', true)
            ->where('expires_at', '>', now());
    }

    /**
     * @param  int[]  $profileIds
     * @return array<int, int[]>
     */
    protected function positions(array $profileIds): array
    {
        if (! $profileIds) {
            return [];
        }

        return $this->live()
            ->whereIn('profile_id', $profileIds)
            ->orderBy('id')
            ->get(['id', 'profile_id'])
            ->groupBy('profile_id')
            ->map(fn ($items) => $items->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->all();
    }

    /**
     * @param  int[]  $profileIds
     * @return array<int, int>
     */
    protected function users(array $profileIds): array
    {
        return $profileIds
            ? User::query()->whereIn('profile_id', $profileIds)->pluck('id', 'profile_id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    protected function present(Story $story, array $positions, array $users): ?array
    {
        $account = AccountService::get($story->profile_id, true);

        if (! $account) {
            return null;
        }

        $ids = $positions[$story->profile_id] ?? [(int) $story->id];
        $index = array_search((int) $story->id, $ids, true);

        return [
            'id' => (string) $story->id,
            'type' => $story->type === 'video' ? 'video' : 'photo',
            'src' => $story->path ? url(Storage::url($story->path)) : $story->media_url,
            'local' => (bool) $story->local,
            'account' => [
                'id' => (string) $account['id'],
                'acct' => $account['acct'] ?? $account['username'] ?? null,
                'avatar' => $account['avatar'] ?? null,
                'user_id' => isset($users[$story->profile_id]) ? (string) $users[$story->profile_id] : null,
            ],
            'views' => (int) $story->view_count,
            'position' => $index === false ? 1 : $index + 1,
            'count' => max(1, count($ids)),
            'created_at' => $story->created_at?->toJSON(),
            'expires_at' => $story->expires_at?->toJSON(),
        ];
    }

    protected function settings(): array
    {
        return [
            'enabled' => (bool) config_cache('instance.stories.enabled'),
            'federation' => StoryService::federationEnabled(),
            'replies' => StoryService::repliesEnabled(),
            'max_video_seconds' => StoryService::maxVideoSeconds(),
            'max_per_day' => StoryService::maxPerDay(),
            'video_limits' => StoryService::VIDEO_LIMITS,
        ];
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 120, function () {
            $day = now()->subDay();
            $posted = Story::query()->where('local', true)->where('created_at', '>', $day);
            $postedTotal = (clone $posted)->count();

            try {
                $views = DB::table('story_views')->where('created_at', '>', $day)->count();
            } catch (Throwable) {
                $views = 0;
            }

            return [
                'live' => $this->live()->count(),
                'accounts' => $this->live()->distinct()->count('profile_id'),
                'posted_today' => $postedTotal,
                'video_share' => $postedTotal ? (int) round(((clone $posted)->where('type', 'video')->count() / $postedTotal) * 100) : null,
                'views_today' => $views,
                'storage' => (int) Story::query()->where('local', true)->sum('size'),
            ];
        });
    }
}
