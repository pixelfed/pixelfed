<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Models\AdminAuditLog;
use App\Models\AdminShadowFilter;
use App\Models\Follower;
use App\Models\Instance;
use App\Models\ModeratedProfile;
use App\Models\Profile;
use App\Models\Report;
use App\Models\SensitiveProfile;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\FeedFilterService;
use App\Services\Admin\ModerationService;
use App\Services\Admin\StaffService;
use App\Services\SensitiveProfileService;
use App\Services\SnowflakeService;
use App\Util\ActivityPub\Helpers;
use App\Util\Database\DatabaseDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Throwable;

class RemoteAccountsController extends AdminApiController
{
    public const FILTERS = ['all', 'rules', 'filtered', 'reported', 'new'];

    public const SORTS = ['newest', 'oldest', 'most_posts', 'fewest_posts', 'most_followers', 'fewest_followers'];

    public const ACTIONS = ['feed_hide', 'feed_show', 'refresh', 'remove'];

    private const PER_PAGE = 25;

    private const STATS_KEY = 'pf:admin:remote-accounts:stats:v1';

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'users.view');

        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:300',
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $query = $this->filtered($data['filter'] ?? 'all', trim((string) ($data['q'] ?? '')));

        $profiles = $this->sorted($query, $data['sort'] ?? 'newest')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $more = $profiles->count() > self::PER_PAGE;
        $profiles = $profiles->take(self::PER_PAGE)->values();

        return $this->json([
            'data' => $this->rows($profiles),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $more,
            ],
            'stats' => $this->stats(),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        return $this->json($this->detail($this->findProfile($id), $actor));
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
            'reason' => 'sometimes|nullable|string|max:500',
        ]);

        $profile = $this->findProfile($id);
        $action = $data['action'];
        $reason = isset($data['reason']) && trim((string) $data['reason']) !== '' ? trim(strip_tags((string) $data['reason'])) : null;

        if ($action === 'feed_hide') {
            FeedFilterService::hide($profile, (int) $actor->profile_id, $reason);
        }

        if ($action === 'feed_show') {
            FeedFilterService::show($profile);
        }

        if ($action === 'refresh') {
            $key = 'pf:admin:remote-refresh:'.$profile->id;

            if (RateLimiter::tooManyAttempts($key, 1)) {
                return $this->json(['message' => 'This account was refreshed a moment ago. Try again in a minute.'], 429);
            }

            RateLimiter::increment($key, 60);

            $refreshed = null;

            try {
                $refreshed = $profile->remote_url ? Helpers::profileUpdateOrCreate($profile->remote_url) : null;
            } catch (Throwable) {
                $refreshed = null;
            }

            if (! $refreshed) {
                return $this->json(['message' => 'Their server did not answer with this profile. It may be down, or the account may be gone.'], 502);
            }

            $profile = $refreshed;
            AccountService::del((int) $profile->id);
        }

        if ($action === 'remove') {
            $acct = ltrim((string) $profile->username, '@');
            $profile->status = 'delete';
            $profile->save();
            AccountService::del((int) $profile->id);
            DeleteRemoteProfilePipeline::dispatch($profile)->onQueue('delete');
            Cache::forget(self::STATS_KEY);

            $this->audit($actor, 'remote_account.remove', 'profile', (int) $profile->id, ['acct' => $acct, 'reason' => $reason]);

            return $this->json(['removed' => true, 'id' => (string) $profile->id]);
        }

        Cache::forget(self::STATS_KEY);
        $this->audit($actor, 'remote_account.'.$action, 'profile', (int) $profile->id, array_filter([
            'acct' => ltrim((string) $profile->username, '@'),
            'reason' => $reason,
        ]));

        return $this->json($this->detail($profile->refresh(), $actor));
    }

    public function sensitiveProfile(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'labels' => 'required|array|min:1',
            'labels.*' => ['string', Rule::in(SensitiveProfileService::LABELS)],
            'note' => 'sometimes|nullable|string|max:'.SensitiveProfileService::NOTE_MAX,
        ]);

        abort_if(in_array('other', $data['labels'], true) && blank($data['note'] ?? null), 422, 'Describe what Other covers.');

        $profile = $this->findProfile($id);
        $labels = SensitiveProfileService::set($profile, $data['labels'], $data['note'] ?? null, (int) $actor->id);
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'remote_account.sensitive_profile', 'profile', (int) $profile->id, [
            'acct' => ltrim((string) $profile->username, '@'),
            'labels' => $labels['labels'],
            'note' => $labels['note'],
        ]);

        return $this->json($this->detail($profile->refresh(), $actor));
    }

    public function clearSensitiveProfile(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $profile = $this->findProfile($id);
        SensitiveProfileService::clear($profile);
        Cache::forget(self::STATS_KEY);

        $this->audit($actor, 'remote_account.sensitive_profile_removed', 'profile', (int) $profile->id, [
            'acct' => ltrim((string) $profile->username, '@'),
        ]);

        return $this->json($this->detail($profile->refresh(), $actor));
    }

    protected function findProfile($id): Profile
    {
        abort_unless(is_numeric($id), 404);

        $profile = Profile::query()->findOrFail((int) $id);

        abort_if($profile->domain === null || $profile->private_key !== null, 404);
        abort_if($profile->status === 'delete', 404);

        return $profile;
    }

    /**
     * @return Builder<Profile>
     */
    protected function filtered(string $filter, string $q): Builder
    {
        $query = Profile::query()
            ->whereNotNull('domain')
            ->whereNull('private_key')
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'delete'));

        match ($filter) {
            'rules' => $query->where(function ($w) {
                $w->whereIn('id', ModeratedProfile::query()->select('profile_id')->whereNotNull('profile_id'))
                    ->orWhereIn('remote_url', ModeratedProfile::query()->select('profile_url')->whereNotNull('profile_url'))
                    ->orWhereIn('id', SensitiveProfile::query()->select('profile_id'));
            }),
            'filtered' => $query->whereIn('id', AdminShadowFilter::query()
                ->select('item_id')
                ->whereIn('item_type', [Profile::class, 'App\\Profile'])
                ->where('active', true)
                ->where('hide_from_public_feeds', true)),
            'reported' => $query->whereIn('id', Report::query()->select('reported_profile_id')->whereNull('admin_seen')),
            'new' => $query->where('id', '>', $this->newSince()),
            default => null,
        };

        return $q === '' ? $query : $this->search($query, $q);
    }

    /**
     * @param  Builder<Profile>  $query
     * @return Builder<Profile>
     */
    protected function sorted(Builder $query, string $sort): Builder
    {
        $column = match ($sort) {
            'most_posts', 'fewest_posts' => 'status_count',
            'most_followers', 'fewest_followers' => 'followers_count',
            default => null,
        };

        if ($column === null) {
            return $sort === 'oldest' ? $query->orderBy('id') : $query->orderByDesc('id');
        }

        $direction = str_starts_with($sort, 'most_') ? 'desc' : 'asc';

        return $query
            ->orderBy($column, $direction)
            ->orderBy('id', $direction);
    }

    protected function newSince(): int
    {
        return (int) SnowflakeService::byDate(now()->subDays(7));
    }

    /**
     * @param  Builder<Profile>  $query
     * @return Builder<Profile>
     */
    protected function search(Builder $query, string $q): Builder
    {
        if (preg_match('~^https?://~i', $q)) {
            return $query->where(fn ($w) => $w->where('remote_url', $q)->orWhere('webfinger', $q));
        }

        if (preg_match('/^server:\s*(\S+)$/i', $q, $m)) {
            return $query->where('domain', strtolower($m[1]));
        }

        $term = ltrim($q, '@');
        $like = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';

        if (str_contains($term, '@')) {
            return $query->whereRaw("username {$operator} ? ESCAPE '!'", ['@'.$like.'%']);
        }

        return $query->where(function ($w) use ($like, $operator) {
            $w->whereRaw("username {$operator} ? ESCAPE '!'", ['@'.$like.'%'])
                ->orWhereRaw("name {$operator} ? ESCAPE '!'", ['%'.$like.'%'])
                ->orWhereRaw("domain {$operator} ? ESCAPE '!'", [$like.'%']);
        });
    }

    /**
     * @param  Collection<int, Profile>  $profiles
     * @return list<array<string, mixed>>
     */
    protected function rows(Collection $profiles): array
    {
        $ids = $profiles->pluck('id')->all();
        $urls = $profiles->pluck('remote_url')->filter()->all();

        $rules = $ids ? ModeratedProfile::query()
            ->where(fn ($w) => $w->whereIn('profile_id', $ids)->orWhereIn('profile_url', $urls ?: ['']))
            ->get() : new Collection;

        $hidden = $ids ? AdminShadowFilter::query()
            ->whereIn('item_type', [Profile::class, 'App\\Profile'])
            ->whereIn('item_id', $ids)
            ->where('active', true)
            ->where('hide_from_public_feeds', true)
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->all() : [];

        $reports = $ids ? Report::query()
            ->whereIn('reported_profile_id', $ids)
            ->whereNull('admin_seen')
            ->selectRaw('reported_profile_id, count(*) as total')
            ->groupBy('reported_profile_id')
            ->pluck('total', 'reported_profile_id')
            ->all() : [];

        return $profiles->map(function (Profile $profile) use ($rules, $hidden, $reports) {
            $rule = $rules->first(fn (ModeratedProfile $r) => (int) $r->profile_id === (int) $profile->id
                || ($profile->remote_url && $r->profile_url === $profile->remote_url));

            return $this->row($profile, $rule, in_array((int) $profile->id, $hidden, true), (int) ($reports[$profile->id] ?? 0));
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(Profile $profile, ?ModeratedProfile $rule, bool $feedHidden, int $openReports): array
    {
        $account = AdminPresenter::account((int) $profile->id);

        return [
            'id' => (string) $profile->id,
            'acct' => ltrim((string) $profile->username, '@'),
            'display_name' => (string) ($profile->name ?? ''),
            'emojis' => $account['emojis'] ?? [],
            'avatar' => $account['avatar'] ?? null,
            'domain' => (string) $profile->domain,
            'url' => $profile->remote_url ?: ($account['url'] ?? null),
            'posts' => (int) ($profile->status_count ?? 0),
            'followers' => (int) $profile->followers_count,
            'following' => (int) $profile->following_count,
            'first_seen_at' => $profile->created_at?->toIso8601String(),
            'last_post_at' => $profile->last_status_at?->toIso8601String(),
            'rule' => $rule ? $this->rule($rule) : null,
            'sensitive_profile' => SensitiveProfileService::labels($profile->id),
            'feed_hidden' => $feedHidden,
            'open_reports' => $openReports,
        ];
    }

    /**
     * @return array{id: string, blocked: bool, sensitive: bool, unlisted: bool, note: string|null}
     */
    protected function rule(ModeratedProfile $rule): array
    {
        return [
            'id' => (string) $rule->id,
            'blocked' => (bool) $rule->is_banned,
            'sensitive' => (bool) $rule->is_nsfw,
            'unlisted' => (bool) $rule->is_unlisted,
            'note' => $rule->note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function detail(Profile $profile, User $actor): array
    {
        $rule = ModeratedProfile::query()
            ->where(function ($w) use ($profile) {
                $w->where('profile_id', $profile->id);
                if ($profile->remote_url) {
                    $w->orWhere('profile_url', $profile->remote_url);
                }
            })
            ->first();

        $openReports = Report::query()->where('reported_profile_id', $profile->id)->whereNull('admin_seen')->count();
        $row = $this->row($profile, $rule, FeedFilterService::isHidden((int) $profile->id), $openReports);
        $instance = Instance::query()->where('domain', $profile->domain)->first();
        $canAct = StaffService::can($actor, 'users.act');

        return $row + [
            'bio' => AdminPresenter::text(html_entity_decode(strip_tags((string) $profile->bio), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 500),
            'website' => $profile->website,
            'last_fetched_at' => $profile->last_fetched_at?->toIso8601String(),
            'moved_to' => $profile->moved_to_profile_id ? (AdminPresenter::account((int) $profile->moved_to_profile_id)['acct'] ?? null) : null,
            'server' => [
                'domain' => (string) $profile->domain,
                'software' => $instance?->software,
                'blocked' => $instance ? (bool) $instance->banned : false,
                'limited' => $instance ? (bool) $instance->unlisted : false,
            ],
            'local' => [
                'followers' => Follower::query()
                    ->where('following_id', $profile->id)
                    ->whereIn('profile_id', Profile::query()->select('id')->whereNull('domain'))
                    ->count(),
                'following' => Follower::query()
                    ->where('profile_id', $profile->id)
                    ->whereIn('following_id', Profile::query()->select('id')->whereNull('domain'))
                    ->count(),
            ],
            'posts_preview' => $this->postsPreview($profile),
            'reports_list' => $this->reportsList($profile),
            'history' => $this->history($profile),
            'can' => [
                'act' => $canAct,
                'rules' => StaffService::can($actor, 'servers'),
                'refresh' => $canAct && (bool) $profile->remote_url,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function postsPreview(Profile $profile): array
    {
        return Status::query()
            ->where('profile_id', $profile->id)
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->whereIn('scope', ['public', 'unlisted'])
            ->orderByDesc('id')
            ->limit(9)
            ->pluck('id')
            ->map(function ($id) {
                $status = AdminPresenter::status((int) $id);

                if (! $status) {
                    return null;
                }

                return [
                    'id' => $status['id'],
                    'url' => $status['url'],
                    'image' => $status['media'][0]['preview_url'] ?? null,
                    'text' => AdminPresenter::text($status['text'], 80),
                    'emojis' => $status['emojis'],
                    'sensitive' => $status['sensitive'],
                    'held' => false,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function reportsList(Profile $profile): array
    {
        return Report::query()
            ->where('reported_profile_id', $profile->id)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Report $report) => [
                'id' => (string) $report->id,
                'reason' => $report->type ?: 'other',
                'reporter' => AdminPresenter::account($report->profile_id)['acct'] ?? null,
                'object' => match (true) {
                    in_array($report->object_type, ModerationService::STATUS_TYPES, true) => 'post',
                    in_array($report->object_type, ModerationService::PROFILE_TYPES, true) => 'account',
                    in_array($report->object_type, ModerationService::STORY_TYPES, true) => 'story',
                    default => 'other',
                },
                'open' => $report->admin_seen === null,
                'created_at' => $report->created_at?->toJSON(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function history(Profile $profile): array
    {
        $labels = [
            'remote_account.feed_hide' => 'Filtered from feeds',
            'remote_account.feed_show' => 'No longer filtered from feeds',
            'remote_account.refresh' => 'Refreshed from their server',
            'messages.open' => 'Messages opened by staff',
            'messages.remove' => 'A message removed by staff',
        ];

        $events = AdminAuditLog::query()
            ->with('user:id,username')
            ->where('target_type', 'profile')
            ->where('target_id', $profile->id)
            ->whereIn('action', array_keys($labels))
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (AdminAuditLog $log) => [
                'type' => 'staff',
                'text' => $labels[$log->action],
                'at' => $log->created_at?->toJSON(),
                'actor' => $log->user?->username,
            ]);

        $rules = ModeratedProfile::query()
            ->where('profile_id', $profile->id)
            ->pluck('id')
            ->all();

        if ($rules) {
            $events = $events->concat(AdminAuditLog::query()
                ->with('user:id,username')
                ->where('target_type', 'moderated_profile')
                ->whereIn('target_id', $rules)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (AdminAuditLog $log) => [
                    'type' => 'staff',
                    'text' => match ($log->action) {
                        'moderated_profile.create' => 'Profile rules added',
                        'moderated_profile.delete' => 'Profile rules removed',
                        default => 'Profile rules changed',
                    },
                    'at' => $log->created_at?->toJSON(),
                    'actor' => $log->user?->username,
                ]));
        }

        return $events
            ->push(['type' => 'created', 'text' => 'First seen here', 'at' => $profile->created_at?->toJSON(), 'actor' => null])
            ->sortByDesc('at')
            ->take(12)
            ->values()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    protected function stats(): array
    {
        return Cache::remember(self::STATS_KEY, 300, function () {
            $base = fn () => Profile::query()->whereNotNull('domain')->whereNull('private_key')
                ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'delete'));

            return [
                'total' => $base()->count(),
                'new' => $base()->where('id', '>', $this->newSince())->count(),
                'rules' => ModeratedProfile::query()->count(),
                'filtered' => AdminShadowFilter::query()
                    ->whereIn('item_type', [Profile::class, 'App\\Profile'])
                    ->where('active', true)
                    ->where('hide_from_public_feeds', true)
                    ->whereIn('item_id', $base()->select('id'))
                    ->count(),
                'reported' => Report::query()
                    ->whereNull('admin_seen')
                    ->whereIn('reported_profile_id', $base()->select('id'))
                    ->distinct()
                    ->count('reported_profile_id'),
            ];
        });
    }
}
