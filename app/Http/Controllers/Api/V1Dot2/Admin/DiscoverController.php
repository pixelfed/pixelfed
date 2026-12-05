<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Jobs\DiscoverPipeline\RankDiscover;
use App\Models\DiscoverFeedback;
use App\Models\DiscoverRemoval;
use App\Models\DiscoverSetting;
use App\Models\Profile;
use App\Models\Status;
use App\Services\AccountService;
use App\Services\ConfigCacheService;
use App\Services\DiscoverFeedService;
use App\Services\DiscoverRankingService;
use App\Services\DiscoverRemovalService;
use App\Services\PublicContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DiscoverController extends AdminApiController
{
    use ViewsStatuses;

    public const array WINDOWS = [7, 14, 30, 60, 90];

    public const int RANK_EVERY_MINUTES = 15;

    private const int HIDDEN_DAYS = 7;

    private const int PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'discover');

        $lists = DiscoverRankingService::cached();
        $since = Carbon::now()->subDays(self::HIDDEN_DAYS);
        $hides = DiscoverFeedback::query()
            ->where('created_at', '>', $since)
            ->groupBy('kind')
            ->selectRaw('kind, count(*) as total')
            ->pluck('total', 'kind');
        $removed = DiscoverRemoval::query()->groupBy('kind')->selectRaw('kind, count(*) as total')->pluck('total', 'kind');
        $people = DiscoverSetting::query()->groupBy('personalized')->selectRaw('personalized, count(*) as total')->pluck('total', 'personalized');

        return $this->json([
            'lists' => [
                'built_at' => $lists ? Carbon::createFromTimestamp($lists['built_at'])->toIso8601String() : null,
                'every_minutes' => self::RANK_EVERY_MINUTES,
                'for_you' => $lists ? count($lists['for_you']) : 0,
                'trending' => $lists ? count($lists['trending']) : 0,
                'categories' => $lists ? count($lists['categories']) : 0,
                'category_posts' => $lists ? array_sum(array_map('count', $lists['categories'])) : 0,
            ],
            'people' => [
                'personalizing' => (int) ($people[1] ?? 0),
                'turned_off' => (int) ($people[0] ?? 0),
                'getting_picks' => DiscoverSetting::query()->where('personalized', true)->where('personal_at', '>', $since)->count(),
            ],
            'hides' => [
                'not_interested' => (int) ($hides[DiscoverFeedback::KIND_POST] ?? 0),
                'show_fewer' => (int) ($hides[DiscoverFeedback::KIND_AUTHOR] ?? 0),
            ],
            'removed' => [
                'posts' => (int) ($removed[DiscoverRemoval::KIND_POST] ?? 0),
                'accounts' => (int) ($removed[DiscoverRemoval::KIND_ACCOUNT] ?? 0),
            ],
            'hidden' => $this->mostHidden(5),
            'settings' => $this->settingsPayload(),
        ]);
    }

    public function hidden(Request $request): JsonResponse
    {
        $this->staff($request, 'discover');

        $data = $request->validate(['limit' => 'sometimes|integer|min:1|max:50']);

        return $this->json(['data' => $this->mostHidden((int) ($data['limit'] ?? 25))]);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->staff($request, 'discover');

        $data = $request->validate([
            'feed' => 'sometimes|string|max:100',
            'cursor' => 'sometimes|nullable|string|max:20',
        ]);

        $feed = (string) ($data['feed'] ?? DiscoverFeedService::FEED_FOR_YOU);
        $page = DiscoverFeedService::page(null, $feed, $data['cursor'] ?? null, DiscoverFeedService::PAGE_SIZE);

        abort_if($page === null, 404, 'Record not found');

        $statuses = array_values(array_filter(
            $this->statuses($page['ids'], null),
            fn (array $status) => empty($status['sensitive']) && ($status['visibility'] ?? null) === 'public'
        ));

        return $this->json([
            'data' => $statuses,
            'meta' => ['next_cursor' => $page['next_cursor'], 'feed' => $feed],
            'categories' => DiscoverRankingService::activeCategories(),
        ]);
    }

    public function rank(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'discover', true);

        RankDiscover::dispatch()->onQueue('low');
        $this->audit($actor, 'discover.rank');

        return $this->json(['queued' => true], 202);
    }

    public function settings(Request $request): JsonResponse
    {
        $this->staff($request, 'discover');

        return $this->json($this->settingsPayload());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'discover', true);

        $data = $request->validate([
            'public' => 'sometimes|boolean',
            'remote' => 'sometimes|boolean',
            'personalize' => 'sometimes|boolean',
            'window_days' => ['sometimes', 'integer', Rule::in(self::WINDOWS)],
        ]);

        $map = [
            'public' => 'instance.discover.public',
            'remote' => 'pixelfed.discover.remote',
            'personalize' => 'pixelfed.discover.personalize',
            'window_days' => 'pixelfed.discover.window_days',
        ];

        $changed = [];

        foreach ($map as $field => $key) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $next = $field === 'window_days' ? (int) $data[$field] : (bool) $data[$field];
            $current = config_cache($key);

            if ($field === 'window_days' ? (int) $current === $next : (bool) $current === $next) {
                continue;
            }

            ConfigCacheService::put($key, $next);
            $changed[] = $field;
        }

        if (array_intersect($changed, ['remote', 'window_days']) !== []) {
            DiscoverRankingService::forget();
        }

        if ($changed !== []) {
            $this->audit($actor, 'discover.settings', null, null, ['changed' => $changed]);
        }

        return $this->json($this->settingsPayload());
    }

    public function removals(Request $request): JsonResponse
    {
        $this->staff($request, 'discover');

        $data = $request->validate([
            'kind' => ['sometimes', Rule::in(DiscoverRemoval::KINDS)],
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $kind = $data['kind'] ?? DiscoverRemoval::KIND_POST;
        $page = (int) ($data['page'] ?? 1);

        $rows = DiscoverRemoval::query()
            ->where('kind', $kind)
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        return $this->json([
            'data' => $rows->take(self::PER_PAGE)->map(fn (DiscoverRemoval $removal) => $this->presentRemoval($removal))->values()->all(),
            'meta' => ['page' => $page, 'has_more' => $rows->count() > self::PER_PAGE],
        ]);
    }

    public function remove(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'discover', true);

        $data = $request->validate([
            'kind' => ['required', Rule::in(DiscoverRemoval::KINDS)],
            'id' => 'required|integer|min:1',
            'note' => 'sometimes|nullable|string|max:500',
        ]);

        $id = (int) $data['id'];

        if ($data['kind'] === DiscoverRemoval::KIND_POST) {
            $authorId = Status::query()->whereNull('deleted_at')->where('id', $id)->value('profile_id');
            abort_if($authorId === null, 404, 'Record not found');
            $authorId = (int) $authorId;
        } else {
            abort_unless(Profile::query()->whereKey($id)->exists(), 404, 'Record not found');
            $authorId = $id;
        }

        $removal = DiscoverRemovalService::remove($data['kind'], $id, $authorId, (int) $actor->profile_id, $data['note'] ?? null);

        $this->audit(
            $actor,
            $data['kind'] === DiscoverRemoval::KIND_POST ? 'discover.remove_post' : 'discover.keep_out',
            $data['kind'] === DiscoverRemoval::KIND_POST ? 'status' : 'profile',
            $id
        );

        return $this->json($this->presentRemoval($removal), $removal->wasRecentlyCreated ? 201 : 200);
    }

    public function restore(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'discover', true);

        $removal = DiscoverRemoval::query()->findOrFail((int) $id);

        DiscoverRemovalService::restore($removal);
        RankDiscover::dispatch()->onQueue('low');

        $this->audit(
            $actor,
            $removal->kind === DiscoverRemoval::KIND_POST ? 'discover.restore_post' : 'discover.let_in',
            $removal->kind === DiscoverRemoval::KIND_POST ? 'status' : 'profile',
            (int) $removal->target_id
        );

        return $this->json(['deleted' => true]);
    }

    /**
     * @return array{public: bool, remote: bool, personalize: bool, window_days: int, windows: list<int>, editable: bool}
     */
    private function settingsPayload(): array
    {
        return [
            'public' => (bool) config_cache('instance.discover.public'),
            'remote' => DiscoverRankingService::includesRemote(),
            'personalize' => DiscoverFeedService::available(),
            'window_days' => DiscoverRankingService::windowDays(),
            'windows' => self::WINDOWS,
            'editable' => (bool) config('instance.enable_cc'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mostHidden(int $limit): array
    {
        $rows = DiscoverFeedback::query()
            ->where('created_at', '>', Carbon::now()->subDays(self::HIDDEN_DAYS))
            ->whereNotNull('author_id')
            ->groupBy('author_id')
            ->selectRaw('author_id, count(distinct profile_id) as people, sum(case when kind = ? then 1 else 0 end) as posts, sum(case when kind = ? then 1 else 0 end) as authors', [DiscoverFeedback::KIND_POST, DiscoverFeedback::KIND_AUTHOR])
            ->orderByDesc('people')
            ->orderByDesc('author_id')
            ->limit($limit)
            ->get();

        $keptOut = DiscoverRemoval::query()
            ->where('kind', DiscoverRemoval::KIND_ACCOUNT)
            ->whereIn('target_id', $rows->pluck('author_id')->all())
            ->pluck('id', 'target_id');

        $out = [];

        foreach ($rows as $row) {
            $authorId = (int) $row->author_id;
            $account = AccountService::get($authorId, true);

            if (! is_array($account)) {
                continue;
            }

            $created = isset($account['created_at']) ? Carbon::parse($account['created_at']) : null;

            $out[] = [
                'account' => $account,
                'hidden_by' => (int) $row->people,
                'not_interested' => (int) $row->posts,
                'show_fewer' => (int) $row->authors,
                'new' => $created !== null && $created->gt(Carbon::now()->subDays(7)),
                'remote' => ! ($account['local'] ?? true),
                'removal_id' => isset($keptOut[$authorId]) ? (string) $keptOut[$authorId] : null,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRemoval(DiscoverRemoval $removal): array
    {
        $post = null;

        if ($removal->kind === DiscoverRemoval::KIND_POST) {
            $status = PublicContentService::status((int) $removal->target_id);
            $media = is_array($status) ? ($status['media_attachments'][0] ?? null) : null;
            $post = [
                'id' => (string) $removal->target_id,
                'url' => is_array($status) ? ($status['url'] ?? null) : null,
                'preview_url' => is_array($media) ? ($media['preview_url'] ?? $media['url'] ?? null) : null,
            ];
        }

        $accountId = $removal->kind === DiscoverRemoval::KIND_POST ? $removal->author_id : $removal->target_id;

        return [
            'id' => (string) $removal->id,
            'kind' => $removal->kind,
            'target_id' => (string) $removal->target_id,
            'note' => $removal->note,
            'created_at' => $removal->created_at?->toIso8601String(),
            'post' => $post,
            'account' => $accountId ? AccountService::get((int) $accountId, true) : null,
            'removed_by' => $removal->removed_by ? AccountService::get((int) $removal->removed_by, true) : null,
        ];
    }
}
