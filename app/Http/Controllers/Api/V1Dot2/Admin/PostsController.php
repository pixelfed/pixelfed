<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Hashtag;
use App\Models\Profile;
use App\Models\Report;
use App\Models\Status;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\ModerationService;
use App\Services\SnowflakeService;
use App\Services\StatusService;
use App\Util\Database\DatabaseDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class PostsController extends AdminApiController
{
    public const FILTERS = ['all', 'local', 'remote', 'photos', 'videos', 'sensitive'];

    public const MEDIA_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album'];

    public const VIDEO_TYPES = ['video', 'video:album', 'photo:video:album'];

    public const ACTIONS = ['cw', 'uncw', 'unlist', 'delete'];

    public const CAPTION_DAYS = 7;

    private const PER_PAGE = 40;

    private const STATS_KEY = 'pf:admin:posts:stats:v1';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'posts');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:255',
            'max_id' => 'sometimes|nullable|string|regex:/^\d{1,20}$/',
        ]);

        $filter = $data['filter'] ?? 'all';
        $search = $this->search(trim((string) ($data['q'] ?? '')));

        $query = Status::query()
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->whereIn('type', self::MEDIA_TYPES);

        match ($filter) {
            'local' => $query->where('local', true),
            'remote' => $query->where('local', false),
            'photos' => $query->whereNotIn('type', self::VIDEO_TYPES),
            'videos' => $query->whereIn('type', self::VIDEO_TYPES),
            'sensitive' => $query->where('is_nsfw', true),
            default => null,
        };

        if ($search['apply'] === false) {
            $rows = collect();
        } else {
            if ($search['apply']) {
                ($search['apply'])($query);
            }

            $rows = $query
                ->when(! empty($data['max_id']), fn ($q) => $q->where('id', '<', $data['max_id']))
                ->orderByDesc('id')
                ->limit(self::PER_PAGE + 1)
                ->get(['id', 'profile_id', 'type', 'is_nsfw', 'local']);
        }

        $hasMore = $rows->count() > self::PER_PAGE;
        $rows = $rows->take(self::PER_PAGE);

        return $this->json([
            'data' => $rows->map(fn (Status $status) => $this->tile($status))->filter()->values()->all(),
            'meta' => [
                'next_max_id' => $hasMore ? (string) $rows->last()?->id : null,
                'search' => $search['label'],
            ],
            'stats' => $this->stats(),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $this->staff($request, 'posts');

        return $this->json($this->detail($this->findStatus($id)));
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'posts', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
        ]);

        $status = $this->findStatus($id);
        $protected = $this->protectedReason($status);

        if ($protected) {
            return $this->json(['message' => $protected], 422);
        }

        $action = $data['action'];

        if ($action === 'delete') {
            $detail = $this->detail($status);
            ModerationService::deleteStatus($status);
            Report::query()
                ->whereIn('object_type', ModerationService::STATUS_TYPES)
                ->where('object_id', $status->id)
                ->whereNull('admin_seen')
                ->update(['admin_seen' => now()]);
            Cache::forget(self::STATS_KEY);
            $this->audit($actor, 'post.delete', 'status', (int) $status->id, [
                'account' => $detail['account']['acct'] ?? null,
                'local' => (bool) $status->local,
            ]);

            return $this->json(['deleted' => true, 'id' => (string) $status->id]);
        }

        if ($action === 'unlist') {
            if ($status->scope !== 'public') {
                return $this->json(['message' => 'Only public posts can be removed from public feeds.'], 422);
            }

            ModerationService::unlistStatus($status, $actor);
            $this->audit($actor, 'post.unlist', 'status', (int) $status->id);

            return $this->json($this->detail($status->refresh()));
        }

        ModerationService::markSensitive($status, $action === 'cw', $actor);
        Cache::forget(self::STATS_KEY);
        $this->audit($actor, $action === 'cw' ? 'post.cw' : 'post.uncw', 'status', (int) $status->id);

        return $this->json($this->detail($status->refresh()));
    }

    protected function findStatus($id): Status
    {
        abort_unless(is_numeric($id), 404);

        return Status::query()->findOrFail((int) $id);
    }

    protected function protectedReason(Status $status): ?string
    {
        $user = $status->profile?->user;

        return $user && $user->is_admin ? 'Posts by admins cannot be moderated here.' : null;
    }

    /**
     * @return array{apply: (callable(Builder): void)|false|null, label: array{kind: string, text: string}|null}
     */
    protected function search(string $q): array
    {
        if ($q === '') {
            return ['apply' => null, 'label' => null];
        }

        if (preg_match('~^https?://~i', $q)) {
            $id = preg_match('~/(?:p/[^/]+|i/web/post|statuses|notes)/(\d{6,20})/?(?:[?#].*)?$~', $q, $m) ? $m[1] : null;

            return [
                'apply' => fn (Builder $query) => $query->where(function ($w) use ($q, $id) {
                    $w->where('url', $q)->orWhere('uri', $q)->orWhere('object_url', $q);
                    if ($id) {
                        $w->orWhere('id', $id);
                    }
                }),
                'label' => ['kind' => 'link', 'text' => 'The post at this link'],
            ];
        }

        if (preg_match('/^\d{6,20}$/', $q)) {
            return [
                'apply' => fn (Builder $query) => $query->where('id', $q),
                'label' => ['kind' => 'id', 'text' => 'Post '.$q],
            ];
        }

        if (str_starts_with($q, '#')) {
            $name = ltrim($q, '#');
            $tag = $name === '' ? null : Hashtag::query()
                ->where('name', $name)
                ->orWhere('slug', mb_strtolower($name))
                ->first();

            if (! $tag) {
                return ['apply' => false, 'label' => ['kind' => 'missing', 'text' => 'Nobody has used #'.$name.' here']];
            }

            return [
                'apply' => fn (Builder $query) => $query->whereIn('id', function ($sub) use ($tag) {
                    $sub->select('status_id')->from('status_hashtags')->where('hashtag_id', $tag->id);
                }),
                'label' => ['kind' => 'hashtag', 'text' => 'Posts tagged #'.$tag->name],
            ];
        }

        if (str_starts_with($q, '@') || preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $q)) {
            $handle = ltrim($q, '@');
            $profile = str_contains($handle, '@')
                ? Profile::query()->where('username', '@'.$handle)->first()
                : Profile::query()->whereNull('domain')->where('username', $handle)->first();

            if (! $profile) {
                return ['apply' => false, 'label' => ['kind' => 'missing', 'text' => 'No account called @'.$handle]];
            }

            return [
                'apply' => fn (Builder $query) => $query->where('profile_id', $profile->id),
                'label' => ['kind' => 'account', 'text' => 'Posts by @'.ltrim((string) $profile->username, '@')],
            ];
        }

        $like = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';
        $since = SnowflakeService::byDate(now()->subDays(self::CAPTION_DAYS));

        return [
            'apply' => fn (Builder $query) => $query
                ->where('id', '>', $since)
                ->whereRaw("caption {$operator} ? ESCAPE '!'", [$like]),
            'label' => ['kind' => 'caption', 'text' => 'Captions from the last '.self::CAPTION_DAYS.' days'],
        ];
    }

    protected function tile(Status $status): ?array
    {
        $post = StatusService::get($status->id, false);

        if (! $post) {
            return null;
        }

        $media = $post['media_attachments'] ?? [];
        $first = $media[0] ?? null;
        $account = $post['account'] ?? [];

        return [
            'id' => (string) $status->id,
            'preview' => $first['preview_url'] ?? ($first['url'] ?? null),
            'blurhash' => $first['blurhash'] ?? null,
            'media_count' => count($media),
            'video' => in_array($status->type, self::VIDEO_TYPES, true),
            'sensitive' => (bool) $status->is_nsfw,
            'local' => (bool) $status->local,
            'acct' => $account['acct'] ?? null,
        ];
    }

    protected function detail(Status $status): array
    {
        $post = AdminPresenter::status((int) $status->id);
        $account = AdminPresenter::account($status->profile_id ? (int) $status->profile_id : null);
        $profile = $status->profile;

        return [
            'id' => (string) $status->id,
            'url' => $post['url'] ?? $status->url(),
            'text' => $post['text'] ?? AdminPresenter::text($status->caption, 2000),
            'spoiler_text' => $post['spoiler_text'] ?? '',
            'emojis' => $post['emojis'] ?? [],
            'sensitive' => (bool) $status->is_nsfw,
            'visibility' => $post['visibility'] ?? $status->visibility ?? $status->scope,
            'created_at' => $status->created_at?->toJSON(),
            'media' => $post['media'] ?? [],
            'video' => in_array($status->type, self::VIDEO_TYPES, true),
            'local' => (bool) $status->local,
            'server' => $profile?->domain,
            'account' => $account,
            'user_id' => $profile?->user_id ? (string) $profile->user_id : null,
            'likes' => (int) $status->likes_count,
            'comments' => (int) $status->reply_count,
            'shares' => (int) $status->reblogs_count,
            'reports' => Report::query()
                ->whereIn('object_type', ModerationService::STATUS_TYPES)
                ->where('object_id', $status->id)
                ->whereNull('admin_seen')
                ->count(),
            'protected' => $this->protectedReason($status),
            'media_hashes' => BlockedMediaController::summary($status),
        ];
    }

    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 600, function () {
            $day = SnowflakeService::byDate(now()->subDay());
            $month = SnowflakeService::byDate(now()->subDays(30));
            $recent = Status::query()
                ->where('id', '>', $month)
                ->where('local', true)
                ->whereNull('reblog_of_id')
                ->whereNull('in_reply_to_id')
                ->whereIn('type', self::MEDIA_TYPES);
            $recentTotal = (clone $recent)->count();

            return [
                'local' => (int) StatusService::totalLocalStatuses(),
                'today' => Status::query()
                    ->where('id', '>', $day)
                    ->where('local', true)
                    ->whereNull('reblog_of_id')
                    ->count(),
                'remote' => $this->remoteEstimate(),
                'sensitive_share' => $recentTotal ? round(((clone $recent)->where('is_nsfw', true)->count() / $recentTotal) * 100, 1) : null,
                'caption_days' => self::CAPTION_DAYS,
            ];
        });
    }

    protected function remoteEstimate(): ?int
    {
        try {
            if (DatabaseDriver::isPgsql()) {
                $rows = (int) (DB::selectOne("select reltuples::bigint as total from pg_class where relname = 'statuses'")->total ?? 0);
            } elseif (DatabaseDriver::isMysqlMaria()) {
                $rows = (int) (DB::selectOne(
                    'select table_rows as total from information_schema.tables where table_schema = database() and table_name = ?',
                    ['statuses']
                )->total ?? 0);
            } else {
                return Status::query()->where('local', false)->count();
            }

            return $rows > 0 ? max(0, $rows - (int) StatusService::totalLocalStatuses()) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
