<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\AutospamPipeline\AutospamPretrainPipeline;
use App\Models\AccountInterstitial;
use App\Models\Status;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\ModerationService;
use App\Services\Admin\StaffService;
use App\Services\AutospamService;
use App\Services\ConfigCacheService;
use App\Services\RegistrationBlockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class AutospamController extends AdminApiController
{
    public const ACTIONS = [
        'spam' => 'mark-read',
        'not_spam' => 'mark-not-spam',
        'spam_account' => 'mark-all-read',
        'not_spam_account' => 'mark-all-not-spam',
        'delete_account' => 'delete-profile',
        'block_delete_account' => 'delete-profile',
    ];

    public const MIN_TRAINING = 100;

    private const PER_PAGE = 24;

    private const TRAIN_KEY = 'pf:admin:autospam:pretrain:recent';

    private const LAST_RUN_KEY = 'pf:admin:autospam:model-updated-at';

    private const LINKS = ['https://', 'http://', 'hxxps://', 'hxxp://', 'www.', '.com', '.net', '.org'];

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'autospam');

        $data = $request->validate([
            'status' => 'sometimes|in:held,spam,released',
            'kind' => 'sometimes|in:all,post,comment',
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $status = $data['status'] ?? 'held';
        $kind = $data['kind'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);

        $items = $this->kinded($this->scoped($status), $kind)
            ->with('user.profile')
            ->when($status === 'held', fn ($q) => $q->orderByDesc('account_interstitials.id'), fn ($q) => $q->orderByDesc('account_interstitials.appeal_handled_at'))
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get(['account_interstitials.*']);

        $hasMore = $items->count() > self::PER_PAGE;
        $items = $items->take(self::PER_PAGE);

        $repeats = AccountInterstitial::query()
            ->where('type', 'post.autospam')
            ->whereNull('appeal_handled_at')
            ->whereIn('user_id', $items->pluck('user_id')->filter()->unique()->values())
            ->selectRaw('user_id, count(*) as held_count')
            ->groupBy('user_id')
            ->pluck('held_count', 'user_id');

        return $this->json([
            'data' => $items->map(fn (AccountInterstitial $item) => $this->card($item, (int) ($repeats[$item->user_id] ?? 0)))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'kinds' => [
                'all' => $this->scoped($status)->count(),
                'post' => $this->kinded($this->scoped($status), 'post')->count(),
                'comment' => $this->kinded($this->scoped($status), 'comment')->count(),
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $this->staff($request, 'autospam');

        $month = now()->subDays(30);
        $handled = AccountInterstitial::query()
            ->where('type', 'post.autospam')
            ->whereNotNull('appeal_handled_at')
            ->where('appeal_handled_at', '>=', $month);

        $confirmed = (clone $handled)->where('is_spam', true)->count();
        $released = (clone $handled)->where('is_spam', false)->count();
        $examples = AccountInterstitial::whereItemType(Status::class)->whereIsSpam(true)->count();

        return $this->json([
            'held' => $this->scoped('held')->count(),
            'held_day' => $this->scoped('held')->where('account_interstitials.created_at', '>=', now()->subDay())->count(),
            'confirmed_month' => $confirmed,
            'released_month' => $released,
            'accuracy' => $confirmed + $released > 0 ? (int) round($confirmed / ($confirmed + $released) * 100) : null,
            'training' => [
                'examples' => $examples,
                'minimum' => self::MIN_TRAINING,
                'last_run_at' => $this->lastRun(),
                'cooling_down' => Cache::has(self::TRAIN_KEY),
            ],
            'settings' => $this->settings(),
        ]);
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'autospam', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
        ]);

        $action = $data['action'];
        $item = AccountInterstitial::with('user')
            ->where('type', 'post.autospam')
            ->whereNull('appeal_handled_at')
            ->findOrFail((int) $id);

        $user = $item->user;
        $profile = $user?->profile;
        $blocked = null;

        if (in_array($action, ['delete_account', 'block_delete_account'], true)) {
            abort_unless(StaffService::can($actor, 'users.act'), 403, self::DENIED);

            if (! config('pixelfed.account_deletion')) {
                return $this->json(['error' => 'Account deletion is disabled on this server.'], 422);
            }

            if (! $user || $this->protectedUser($user, $actor)) {
                return $this->json(['error' => ReportsController::PROTECTED], 403);
            }

            if ($action === 'block_delete_account') {
                if ($error = ModerationService::blockAndDeleteError($user, $profile)) {
                    return $this->json(['error' => $error], 422);
                }

                $blocked = RegistrationBlockService::blockAccount($user, false, $actor->id);
                ModerationService::logBlockAndDelete($actor, $user, $blocked, false);
            }
        }

        if (in_array($action, ['not_spam', 'not_spam_account'], true) && ! $item->status) {
            return $this->json(['error' => 'This post is gone, so it cannot be released.'], 422);
        }

        $closed = in_array($action, ['spam_account', 'not_spam_account'], true)
            ? AccountInterstitial::where('type', 'post.autospam')->whereNull('appeal_handled_at')->where('user_id', $item->user_id)->count()
            : 1;

        ModerationService::spamAction($item, self::ACTIONS[$action], $actor);

        Cache::forget('admin-dash:reports:spam-count');

        if ($profile) {
            Cache::forget('pf:bouncer_v0:exemption_by_pid:'.$profile->id);
            Cache::forget('pf:bouncer_v0:recent_by_pid:'.$profile->id);
        }

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'autospam.'.$action, 'autospam', $item->id, array_filter([
            'account' => $user?->username,
            'status_id' => $item->item_id ? (string) $item->item_id : null,
            'closed' => $closed,
            'blocked' => $blocked['blocked'] ?? null,
        ], fn ($value) => $value !== null));

        return $this->json([
            'ok' => true,
            'closed' => $closed,
        ]);
    }

    public function train(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'autospam', true);

        $examples = AccountInterstitial::whereItemType(Status::class)->whereIsSpam(true)->count();

        if ($examples < self::MIN_TRAINING) {
            return $this->json(['error' => 'Autospam needs at least '.self::MIN_TRAINING.' confirmed spam posts before it can train.'], 422);
        }

        if (! Cache::add(self::TRAIN_KEY, 1, 1800)) {
            return $this->json(['error' => 'Training ran recently. Try again in 30 minutes.'], 429);
        }

        AutospamPretrainPipeline::dispatch();
        Cache::forget(self::LAST_RUN_KEY);

        $this->audit($actor, 'autospam.train', null, null, ['examples' => $examples]);

        return $this->json(['ok' => true, 'examples' => $examples]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'autospam', true);

        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'filter' => 'sometimes|boolean',
        ]);

        $before = $this->settings();

        if (array_key_exists('enabled', $data) && (bool) $data['enabled'] !== $before['enabled']) {
            ConfigCacheService::put('pixelfed.bouncer.enabled', (bool) $data['enabled']);
        }

        if (array_key_exists('filter', $data) && (bool) $data['filter'] !== $before['filter']) {
            ConfigCacheService::put('autospam.nlp.enabled', (bool) $data['filter']);
        }

        Cache::forget(AutospamService::CHCKD_CACHE_KEY);

        $after = $this->settings();

        if ($after !== $before) {
            $this->audit($actor, 'settings.autospam', null, null, [
                'from' => array_intersect_key($before, array_flip(['enabled', 'filter'])),
                'to' => array_intersect_key($after, array_flip(['enabled', 'filter'])),
            ]);
        }

        return $this->json($after);
    }

    protected function scoped(string $status): Builder
    {
        return AccountInterstitial::query()
            ->where('account_interstitials.type', 'post.autospam')
            ->when($status === 'held', fn ($q) => $q->whereNull('account_interstitials.appeal_handled_at'))
            ->when($status === 'spam', fn ($q) => $q->whereNotNull('account_interstitials.appeal_handled_at')->where('account_interstitials.is_spam', true))
            ->when($status === 'released', fn ($q) => $q->whereNotNull('account_interstitials.appeal_handled_at')->where('account_interstitials.is_spam', false));
    }

    protected function kinded(Builder $query, string $kind): Builder
    {
        if ($kind === 'all') {
            return $query;
        }

        return $query
            ->join('statuses', 'statuses.id', '=', 'account_interstitials.item_id')
            ->when($kind === 'comment', fn ($q) => $q->whereNotNull('statuses.in_reply_to_id'), fn ($q) => $q->whereNull('statuses.in_reply_to_id'));
    }

    protected function card(AccountInterstitial $item, int $heldFromAccount): array
    {
        $meta = json_decode((string) $item->meta, true) ?: [];
        $status = AdminPresenter::status($item->item_id ? (int) $item->item_id : null);
        $profileId = $item->user?->profile_id;
        $account = AdminPresenter::account($profileId ? (int) $profileId : null);

        return [
            'id' => (string) $item->id,
            'kind' => $status && $status['in_reply_to_id'] ? 'comment' : 'post',
            'held_at' => $item->created_at?->toJSON(),
            'decided_at' => $item->appeal_handled_at ? now()->parse($item->appeal_handled_at)->toJSON() : null,
            'verdict' => $item->appeal_handled_at ? ($item->is_spam ? 'spam' : 'not_spam') : null,
            'appealed' => $item->appeal_requested_at !== null,
            'status' => $status,
            'text' => $status['text'] ?? AdminPresenter::text($meta['caption'] ?? null, 2000),
            'url' => $status['url'] ?? ($meta['url'] ?? null),
            'gone' => $status === null,
            'account' => $account,
            'signals' => $this->signals($item, $meta, $heldFromAccount),
        ];
    }

    protected function signals(AccountInterstitial $item, array $meta, int $heldFromAccount): array
    {
        $signals = [];
        $caption = (string) ($meta['caption'] ?? '');

        if ($caption !== '' && Str::contains(Str::lower($caption), self::LINKS)) {
            $signals[] = ['key' => 'link'];
        }

        $profile = $item->user?->profile;

        if ($profile && $profile->created_at && $item->created_at) {
            $minutes = $profile->created_at->diffInMinutes($item->created_at, true);

            $age = match (true) {
                $minutes < 60 => 'hour',
                $minutes < 1440 => 'day',
                $minutes < 10080 => 'week',
                $minutes < 262800 => 'months',
                default => null,
            };

            if ($age) {
                $signals[] = ['key' => 'new_account', 'value' => $age];
            }

            if ($age && $profile->bio && $profile->website) {
                $signals[] = ['key' => 'website'];
            }
        }

        if ($heldFromAccount > 1) {
            $signals[] = ['key' => 'repeat', 'value' => $heldFromAccount];
        }

        return $signals;
    }

    protected function settings(): array
    {
        return [
            'enabled' => (bool) config_cache('pixelfed.bouncer.enabled'),
            'filter' => (bool) config_cache('autospam.nlp.enabled'),
            'filter_ready' => (bool) AutospamService::eligible(),
            'filter_active' => AutospamService::active(),
            'account_deletion' => (bool) config('pixelfed.account_deletion'),
        ];
    }

    protected function lastRun(): ?string
    {
        return Cache::remember(self::LAST_RUN_KEY, 600, function () {
            try {
                if (! Storage::exists(AutospamService::MODEL_FILE_PATH)) {
                    return null;
                }

                return now()->setTimestamp(Storage::lastModified(AutospamService::MODEL_FILE_PATH))->toJSON();
            } catch (Throwable) {
                return null;
            }
        });
    }

    protected function protectedUser(?User $user, User $actor): bool
    {
        return $user !== null && ($user->is_admin || (! $actor->is_admin && StaffService::isStaff($user)));
    }
}
