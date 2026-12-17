<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\NewsroomPipeline\NewsroomNotificationPurge;
use App\Jobs\NewsroomPipeline\NewsroomNotify;
use App\Models\Newsroom;
use App\Models\User;
use App\Services\NewsroomService;
use App\Services\SitePageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NewsroomController extends AdminApiController
{
    public const STATES = ['draft', 'publish'];

    private const PER_PAGE = 20;

    private const ACTIVE_KEY = 'pf:admin:newsroom:active:v1';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'newsroom');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $page = (int) ($data['page'] ?? 1);

        $posts = Newsroom::query()
            ->orderByRaw('published_at is null desc')
            ->orderByDesc('published_at')
            ->orderByDesc('updated_at')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $posts->count() > self::PER_PAGE;

        return $this->json([
            'data' => $posts->take(self::PER_PAGE)->map(fn (Newsroom $post) => $this->present($post))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
            'domain' => config('pixelfed.domain.app'),
            'banner_style' => NewsroomService::bannerStyle(),
        ]);
    }

    public function style(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'newsroom', true);

        $data = $request->validate([
            'style' => ['required', 'string', Rule::in(NewsroomService::STYLES)],
        ]);

        $before = NewsroomService::bannerStyle();
        NewsroomService::setBannerStyle($data['style']);

        if ($before !== $data['style']) {
            $this->audit($actor, 'settings.announcement_style', null, null, ['from' => $before, 'to' => $data['style']]);
        }

        return $this->json(['banner_style' => NewsroomService::bannerStyle()]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $this->staff($request, 'newsroom');

        return $this->json($this->present(Newsroom::query()->findOrFail((int) $id), true));
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'newsroom', true);

        $data = $this->validated($request);

        $post = new Newsroom;
        $post->user_id = $actor->id;
        $post->category = 'update';
        $post->slug = $this->slug($data['title']);
        $this->fill($post, $data);
        $post->save();

        $this->saved($post);
        $this->audit($actor, 'newsroom.create', 'newsroom', (int) $post->id, ['title' => $post->title, 'state' => $this->state($post)]);

        return $this->json($this->present($post, true), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'newsroom', true);

        $post = Newsroom::query()->findOrFail((int) $id);
        $data = $this->validated($request, $post);
        $before = $this->state($post);

        if ($post->published_at === null && $post->title !== $data['title']) {
            $post->slug = $this->slug($data['title'], (int) $post->id);
        }

        $this->fill($post, $data);
        $post->save();

        $this->saved($post);
        $this->audit($actor, 'newsroom.update', 'newsroom', (int) $post->id, [
            'title' => $post->title,
            'before' => $before,
            'after' => $this->state($post),
        ]);

        return $this->json($this->present($post, true));
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'newsroom', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(['unpublish', 'archive', 'unarchive'])],
        ]);

        $post = Newsroom::query()->findOrFail((int) $id);

        match ($data['action']) {
            'unpublish' => $post->published_at = null,
            'archive' => $post->show_timeline = false,
            'unarchive' => $post->show_timeline = true,
        };

        $post->save();

        $this->saved($post);
        $this->audit($actor, 'newsroom.'.$data['action'], 'newsroom', (int) $post->id, ['title' => $post->title]);

        return $this->json($this->present($post, true));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'newsroom', true);

        $post = Newsroom::query()->findOrFail((int) $id);
        $postId = (int) $post->id;
        $title = $post->title;
        $notified = $post->notified_at !== null;

        $post->delete();

        NewsroomService::forget($postId);

        if ($notified) {
            NewsroomNotificationPurge::dispatch($postId)->onQueue('low');
        }

        $this->audit($actor, 'newsroom.delete', 'newsroom', $postId, ['title' => $title]);

        return $this->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Newsroom $post = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|min:1|max:100',
            'summary' => 'present|nullable|string|max:200',
            'body' => 'present|nullable|string|max:100000',
            'show_timeline' => 'required|boolean',
            'notify' => 'required|boolean',
            'auth_only' => 'required|boolean',
            'state' => ['required', Rule::in(self::STATES)],
            'publish_at' => 'sometimes|nullable|date',
        ]);

        if ($data['state'] === 'publish' && filled($data['publish_at'] ?? null)) {
            $at = Carbon::parse($data['publish_at']);

            abort_if($at->gt(now()->addYear()), 422, 'Pick a time within the next year.');

            if ($at->lte(now()->addMinute())) {
                $data['publish_at'] = null;
            }
        }

        abort_if($post?->notified_at && ! $data['notify'], 422, 'The notification was already sent and cannot be taken back.');

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(Newsroom $post, array $data): void
    {
        $post->title = trim(strip_tags((string) $data['title']));
        $post->summary = filled($data['summary'] ?? null) ? trim(strip_tags((string) $data['summary'])) : null;
        $body = filled($data['body'] ?? null) ? trim(SitePageService::clean((string) $data['body'])) : '';
        $post->body = trim(strip_tags($body)) !== '' ? $body : null;
        $post->show_link = $post->body !== null;
        $post->show_timeline = (bool) $data['show_timeline'];
        $post->auth_only = (bool) $data['auth_only'];

        if (! $post->notified_at) {
            $post->notify = (bool) $data['notify'];
        }

        if ($data['state'] === 'draft') {
            $post->published_at = null;

            return;
        }

        if (filled($data['publish_at'] ?? null)) {
            $post->published_at = Carbon::parse($data['publish_at']);
        } elseif (! $post->published_at || $post->published_at->isFuture()) {
            $post->published_at = now();
        }
    }

    private function saved(Newsroom $post): void
    {
        NewsroomService::forget();
        NewsroomNotify::schedule($post);
    }

    private function slug(string $title, ?int $ignore = null): string
    {
        $base = Str::slug(Str::limit($title, 80, '')) ?: 'post';
        $slug = $base;

        while (Newsroom::query()->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function state(Newsroom $post): string
    {
        if (! $post->published_at) {
            return 'draft';
        }

        if ($post->published_at->isFuture()) {
            return 'scheduled';
        }

        return $post->show_timeline ? 'live' : 'archived';
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Newsroom $post, bool $full = false): array
    {
        $state = $this->state($post);

        $out = [
            'id' => (string) $post->id,
            'title' => (string) $post->title,
            'summary' => (string) ($post->summary ?? ''),
            'state' => $state,
            'show_timeline' => (bool) $post->show_timeline,
            'notify' => (bool) $post->notify,
            'notified_at' => $post->notified_at?->toIso8601String(),
            'auth_only' => (bool) $post->auth_only,
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'url' => in_array($state, ['live', 'archived'], true) ? $post->permalink() : null,
            'seen' => in_array($state, ['live', 'archived'], true) ? NewsroomService::seen((int) $post->id) : 0,
        ];

        if ($full) {
            $out['body'] = (string) ($post->body ?? '');
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(): array
    {
        $live = Newsroom::query()
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where('show_timeline', true)
            ->orderByDesc('published_at')
            ->first();

        $drafts = Newsroom::query()->whereNull('published_at');
        $scheduled = Newsroom::query()->where('published_at', '>', now());
        $active = (int) Cache::remember(self::ACTIVE_KEY, 3600, fn () => User::query()
            ->whereNull('status')
            ->where('last_active_at', '>=', now()->subDays(30))
            ->count());

        return [
            'live' => $live ? $this->present($live) : null,
            'active' => $active,
            'drafts' => (clone $drafts)->count(),
            'last_draft_at' => (clone $drafts)->max('updated_at') ? Carbon::parse((clone $drafts)->max('updated_at'))->toIso8601String() : null,
            'scheduled' => (clone $scheduled)->count(),
            'next_at' => (clone $scheduled)->min('published_at') ? Carbon::parse((clone $scheduled)->min('published_at'))->toIso8601String() : null,
        ];
    }
}
