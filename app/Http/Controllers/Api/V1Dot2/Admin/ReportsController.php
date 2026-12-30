<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\AccountInterstitial;
use App\Models\CustomEmoji;
use App\Models\DmMessage;
use App\Models\Profile;
use App\Models\RemoteReport;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\ModerationService;
use App\Services\Admin\StaffService;
use App\Services\DirectMessagePayloadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportsController extends AdminApiController
{
    public const REASONS = [
        'spam',
        'sensitive',
        'abusive',
        'underage',
        'violence',
        'copyright',
        'impersonation',
        'scam',
        'terrorism',
    ];

    public const ACTIONS = [
        'dismiss',
        'post.cw',
        'post.unlist',
        'post.private',
        'post.delete',
        'story.delete',
        'story.delete-all',
        'account.cw',
        'account.unlist',
        'account.private',
        'account.delete',
        'account.block-delete',
        'account.block-username-delete',
    ];

    public const REMOTE_ACTIONS = [
        'dismiss' => 'mark-read',
        'dismiss-domain' => 'mark-all-read-by-domain',
        'dismiss-account' => 'mark-all-read-by-username',
        'post.cw' => 'cw-posts',
        'post.unlist' => 'unlist-posts',
        'post.private' => 'private-posts',
        'post.delete' => 'delete-posts',
        'account.cw' => 'cw-all-posts',
        'account.unlist' => 'unlist-all-posts',
        'account.private' => 'private-all-posts',
        'account.delete' => null,
        'account.block-username-delete' => null,
    ];

    public const PROTECTED = 'Only admins can act on staff accounts.';

    private const PER_PAGE = 20;

    private const DETAIL_LIMIT = 100;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'reports');

        $data = $request->validate([
            'status' => 'sometimes|in:open,closed,all',
            'source' => 'sometimes|in:local,remote',
            'reason' => ['sometimes', 'nullable', Rule::in(self::REASONS)],
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $status = $data['status'] ?? 'open';
        $source = $data['source'] ?? 'local';
        $page = (int) ($data['page'] ?? 1);

        [$rows, $hasMore] = $source === 'remote'
            ? $this->remoteRows($status, $page)
            : $this->localRows($status, $data['reason'] ?? null, $page);

        return $this->json([
            'data' => $rows,
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'summary' => $this->summary($status),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'reports');
        $report = Report::findOrFail((int) $id);

        return $this->json($this->detail($report, $actor));
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'reports', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
        ]);

        $report = Report::findOrFail((int) $id);
        $action = $data['action'];
        $context = $this->context($report, $actor);

        if (str_starts_with($action, 'account.')) {
            abort_unless(StaffService::can($actor, 'users.act'), 403, self::DENIED);
        }

        abort_if($action !== 'dismiss' && $context['protected'], 403, self::PROTECTED);

        if (! in_array($action, $context['actions'], true)) {
            return $this->json(['error' => 'That action is not available for this report.'], 422);
        }

        $open = $this->openCount($report);
        $result = $this->apply($report, $action, $actor);

        if (isset($result['error'])) {
            return $this->json(['error' => $result['error']], 422);
        }

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'report.'.$action, 'report', $report->id, array_filter([
            'kind' => $context['kind'],
            'object_id' => (string) $report->object_id,
            'account' => $context['account']['acct'] ?? null,
            'closed' => $open,
        ], fn ($value) => $value !== null));

        return $this->json([
            'ok' => true,
            'closed' => $open,
        ]);
    }

    public function closeReporter(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'reports', true);
        $report = Report::findOrFail((int) $id);

        $closed = ModerationService::closeByReporter($report, $actor);
        $reporter = AdminPresenter::account($report->profile_id);

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'report.close_reporter', 'report', $report->id, [
            'reporter' => $reporter['acct'] ?? null,
            'closed' => $closed,
        ]);

        return $this->json([
            'closed' => $closed,
            'reporter' => $reporter['acct'] ?? null,
        ]);
    }

    public function cleanupPreview(Request $request): JsonResponse
    {
        $this->staff($request, 'reports');

        return $this->json([
            'count' => ModerationService::invalidReports()->count(),
        ]);
    }

    public function cleanup(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'reports', true);

        $closed = ModerationService::invalidReports()->update(['admin_seen' => now()]);

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'report.cleanup', null, null, ['closed' => $closed]);

        return $this->json(['closed' => $closed]);
    }

    public function showRemote(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'reports');
        $report = RemoteReport::findOrFail((int) $id);

        return $this->json($this->remoteDetail($report, $actor));
    }

    public function remoteAction(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'reports', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::REMOTE_ACTIONS))],
        ]);

        $report = RemoteReport::findOrFail((int) $id);
        $action = $data['action'];
        $context = $this->remoteContext($report, $actor);

        if (str_starts_with($action, 'account.')) {
            abort_unless(StaffService::can($actor, 'users.act'), 403, self::DENIED);
        }

        abort_if(! str_starts_with($action, 'dismiss') && $context['protected'], 403, self::PROTECTED);

        if (! in_array($action, $context['actions'], true)) {
            return $this->json(['error' => 'That action is not available for this report.'], 422);
        }

        $result = [];

        if (in_array($action, ['account.delete', 'account.block-username-delete'], true)) {
            $result = ModerationService::remoteDeleteAccount($report, $actor, $action === 'account.block-username-delete');

            if (isset($result['error'])) {
                return $this->json(['error' => $result['error']], 422);
            }
        } else {
            ModerationService::remoteAction($report, self::REMOTE_ACTIONS[$action], $actor);

            if (str_starts_with($action, 'account.') && ! $report->fresh()?->action_taken_at) {
                $report->action_taken_at = now();
                $report->save();
            }
        }

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'remote_report.'.$action, 'remote_report', $report->id, array_filter([
            'server' => $context['instance'],
            'account' => $context['account']['acct'] ?? null,
        ]));

        return $this->json(['ok' => true] + array_intersect_key($result, array_flip(['closed_remote', 'closed_local'])));
    }

    protected function localRows(string $status, ?string $reason, int $page): array
    {
        $groups = $this->scoped(Report::query(), $status)
            ->selectRaw('object_type, object_id, count(*) as reports_count, sum(case when admin_seen is null then 1 else 0 end) as open_count, min(created_at) as first_at, max(created_at) as last_at, max(id) as latest_id')
            ->when($reason, fn ($q) => $q->where('type', $reason))
            ->groupBy('object_type', 'object_id')
            ->when(
                $status === 'open',
                fn ($q) => $q->orderByDesc('reports_count')->orderBy('first_at'),
                fn ($q) => $q->orderByDesc('last_at')
            )
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $groups->count() > self::PER_PAGE;
        $groups = $groups->take(self::PER_PAGE);

        if ($groups->isEmpty()) {
            return [[], false];
        }

        $latest = Report::whereIn('id', $groups->pluck('latest_id'))->get()->keyBy('id');

        $reasons = $this->scoped(Report::query(), $status)
            ->selectRaw('object_type, object_id, type, count(*) as reports_count')
            ->whereIn('object_id', $groups->pluck('object_id')->unique()->values())
            ->groupBy('object_type', 'object_id', 'type')
            ->get();

        $rows = $groups->map(function ($group) use ($latest, $reasons) {
            $report = $latest->get($group->latest_id);

            if (! $report) {
                return null;
            }

            $counts = $reasons
                ->filter(fn ($row) => $row->object_type === $group->object_type && (string) $row->object_id === (string) $group->object_id)
                ->mapWithKeys(fn ($row) => [(string) ($row->type ?: 'other') => (int) $row->reports_count])
                ->sortDesc()
                ->all();

            return $this->row($report, [
                'reports' => (int) $group->reports_count,
                'open' => (int) $group->open_count,
                'first_at' => $group->first_at,
                'last_at' => $group->last_at,
            ], $counts);
        })->filter()->values()->all();

        return [$rows, $hasMore];
    }

    protected function remoteRows(string $status, int $page): array
    {
        $reports = RemoteReport::query()
            ->when($status === 'open', fn ($q) => $q->whereNull('action_taken_at')->orderBy('id'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('action_taken_at')->orderByDesc('id'))
            ->when($status === 'all', fn ($q) => $q->orderByDesc('id'))
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $reports->count() > self::PER_PAGE;

        $rows = $reports->take(self::PER_PAGE)
            ->map(fn (RemoteReport $report) => $this->remoteRow($report))
            ->values()
            ->all();

        return [$rows, $hasMore];
    }

    protected function summary(string $status): array
    {
        $open = Report::whereNull('admin_seen');

        $reasons = $this->scoped(Report::query(), $status)
            ->selectRaw('type, count(*) as reports_count')
            ->groupBy('type')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) ($row->type ?: 'other') => (int) $row->reports_count])
            ->sortDesc()
            ->all();

        $remote = RemoteReport::query()
            ->when($status === 'open', fn ($q) => $q->whereNull('action_taken_at'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('action_taken_at'))
            ->count();

        $oldest = (clone $open)->min('created_at');

        return [
            'open_reports' => (clone $open)->count(),
            'open_items' => DB::query()
                ->fromSub((clone $open)->select('object_type', 'object_id')->groupBy('object_type', 'object_id'), 'grouped')
                ->count(),
            'oldest_at' => $oldest ? now()->parse($oldest)->toJSON() : null,
            'remote' => $remote,
            'remote_open' => RemoteReport::whereNull('action_taken_at')->count(),
            'reasons' => $reasons,
        ];
    }

    protected function scoped($query, string $status)
    {
        return $query
            ->when($status === 'open', fn ($q) => $q->whereNull('admin_seen'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('admin_seen'));
    }

    protected function openCount(Report $report): int
    {
        return Report::query()
            ->where('object_type', $report->object_type)
            ->where('object_id', $report->object_id)
            ->whereNull('admin_seen')
            ->count();
    }

    protected function kind(Report $report, ?array $status): string
    {
        if (in_array($report->object_type, ModerationService::STATUS_TYPES, true)) {
            return $status && $status['in_reply_to_id'] ? 'comment' : 'post';
        }

        if (in_array($report->object_type, ModerationService::PROFILE_TYPES, true)) {
            return 'account';
        }

        if (in_array($report->object_type, ModerationService::STORY_TYPES, true)) {
            return 'story';
        }

        return $report->object_type === DmMessage::class ? 'message' : 'other';
    }

    protected function row(Report $report, array $group, array $reasons): array
    {
        $isStatus = in_array($report->object_type, ModerationService::STATUS_TYPES, true);
        $status = $isStatus ? AdminPresenter::status((int) $report->object_id) : null;
        $kind = $this->kind($report, $status);
        $profileId = $this->profileId($report, $status);
        $preview = ['text' => null, 'emojis' => [], 'image' => null, 'sensitive' => false];
        $gone = false;

        if ($isStatus) {
            $gone = $status === null;
            $preview = [
                'text' => AdminPresenter::text($status['text'] ?? null),
                'emojis' => $status['emojis'] ?? [],
                'image' => $status['media'][0]['preview_url'] ?? null,
                'sensitive' => (bool) ($status['sensitive'] ?? false),
            ];
        } elseif ($kind === 'story') {
            $story = Story::find($report->object_id);
            $gone = $story === null;
            $preview['image'] = $story?->mediaUrl();
        } elseif ($kind === 'message') {
            $message = DmMessage::withTrashed()->find($report->object_id);
            $gone = $message === null;
            $preview['text'] = AdminPresenter::text($message?->body);
            $preview['emojis'] = $message ? CustomEmoji::scan($message->body, false, CustomEmoji::domainFor($message->profile_id)) : [];
        }

        $account = AdminPresenter::account($profileId);

        if ($kind === 'account') {
            $gone = $account === null;
            $preview['text'] = $account['note'] ?? null;
            $preview['emojis'] = $account['emojis'] ?? [];
        }

        return [
            'id' => (string) $report->id,
            'source' => 'local',
            'kind' => $kind,
            'object_id' => (string) $report->object_id,
            'reports' => $group['reports'],
            'open' => $group['open'],
            'reason' => array_key_first($reasons) ?? ($report->type ?: 'other'),
            'reasons' => $reasons,
            'message' => AdminPresenter::text($report->message, 280),
            'first_at' => $this->date($group['first_at']),
            'last_at' => $this->date($group['last_at']),
            'account' => $account,
            'instance' => null,
            'preview' => $preview,
            'gone' => $gone,
        ];
    }

    protected function remoteRow(RemoteReport $report): array
    {
        $statusIds = array_values(array_filter((array) ($report->status_ids ?? [])));
        $status = $statusIds ? AdminPresenter::status((int) $statusIds[0]) : null;
        $account = AdminPresenter::account($report->account_id);

        return [
            'id' => (string) $report->id,
            'source' => 'remote',
            'kind' => $statusIds ? ($status && $status['in_reply_to_id'] ? 'comment' : 'post') : 'account',
            'object_id' => $statusIds ? (string) $statusIds[0] : (string) $report->account_id,
            'reports' => 1,
            'open' => $report->action_taken_at ? 0 : 1,
            'reason' => null,
            'reasons' => [],
            'message' => AdminPresenter::text($report->comment, 280),
            'first_at' => $this->date($report->created_at),
            'last_at' => $this->date($report->created_at),
            'account' => $account,
            'instance' => $this->instance($report),
            'preview' => [
                'text' => $status ? AdminPresenter::text($status['text']) : ($account['note'] ?? null),
                'emojis' => $status ? $status['emojis'] : ($account['emojis'] ?? []),
                'image' => $status['media'][0]['preview_url'] ?? null,
                'sensitive' => (bool) ($status['sensitive'] ?? false),
            ],
            'gone' => $account === null,
            'posts' => count($statusIds),
        ];
    }

    protected function detail(Report $report, User $actor): array
    {
        $reports = Report::query()
            ->where('object_type', $report->object_type)
            ->where('object_id', $report->object_id)
            ->orderBy('created_at')
            ->limit(self::DETAIL_LIMIT)
            ->get();

        $reasons = $reports
            ->groupBy(fn (Report $item) => $item->type ?: 'other')
            ->map(fn (Collection $items) => $items->count())
            ->sortDesc()
            ->all();

        $row = $this->row($report, [
            'reports' => $reports->count(),
            'open' => $reports->whereNull('admin_seen')->count(),
            'first_at' => $reports->min('created_at'),
            'last_at' => $reports->max('created_at'),
        ], $reasons);

        $context = $this->context($report, $actor);
        $status = $row['kind'] === 'post' || $row['kind'] === 'comment' ? AdminPresenter::status((int) $report->object_id) : null;
        $story = $row['kind'] === 'story' ? Story::find($report->object_id) : null;
        $message = $row['kind'] === 'message' ? DmMessage::withTrashed()->with('media')->find($report->object_id) : null;
        $profileId = $context['profile']?->id;
        $user = $context['user'];

        return $row + [
            'status' => $status,
            'story' => $story ? $story->toAdminEntity() : null,
            'direct_message' => $message ? app(DirectMessagePayloadService::class)->message($message, (int) $report->profile_id) : null,
            'reports_list' => $reports->sortByDesc('created_at')->values()->map(fn (Report $item) => [
                'id' => (string) $item->id,
                'reporter' => AdminPresenter::account($item->profile_id),
                'reason' => $item->type ?: 'other',
                'message' => AdminPresenter::text($item->message, 1000),
                'created_at' => $this->date($item->created_at),
                'closed_at' => $this->date($item->admin_seen),
            ])->all(),
            'network' => $user && StaffService::can($actor, 'users.view') ? AdminPresenter::network($user) : null,
            'history' => $profileId ? $this->history($report, $profileId, $user) : null,
            'actions' => $context['actions'],
            'protected' => $context['protected'],
            'account_deletion' => (bool) config('pixelfed.account_deletion'),
        ];
    }

    protected function remoteDetail(RemoteReport $report, User $actor): array
    {
        $context = $this->remoteContext($report, $actor);
        $user = $context['user'];

        $statuses = collect((array) ($report->status_ids ?? []))
            ->filter()
            ->take(20)
            ->map(fn ($id) => AdminPresenter::status((int) $id))
            ->filter()
            ->values()
            ->all();

        return $this->remoteRow($report) + [
            'statuses' => $statuses,
            'uri' => $report->uri,
            'closed_at' => $this->date($report->action_taken_at),
            'network' => $user && StaffService::can($actor, 'users.view') ? AdminPresenter::network($user) : null,
            'history' => $context['profile'] ? [
                'reports' => Report::where('reported_profile_id', $context['profile']->id)->count(),
                'remote' => RemoteReport::where('account_id', $context['profile']->id)->where('id', '!=', $report->id)->count(),
                'held' => $user ? AccountInterstitial::where('user_id', $user->id)->where('type', 'post.autospam')->count() : 0,
                'warnings' => $user ? AccountInterstitial::where('user_id', $user->id)->where('type', '!=', 'post.autospam')->count() : 0,
            ] : null,
            'actions' => $context['actions'],
            'protected' => $context['protected'],
            'account_deletion' => (bool) config('pixelfed.account_deletion'),
        ];
    }

    protected function history(Report $report, int $profileId, ?User $user): array
    {
        return [
            'reports' => Report::query()
                ->where('reported_profile_id', $profileId)
                ->where(fn ($q) => $q->where('object_type', '!=', $report->object_type)->orWhere('object_id', '!=', $report->object_id))
                ->count(),
            'remote' => RemoteReport::where('account_id', $profileId)->count(),
            'held' => $user ? AccountInterstitial::where('user_id', $user->id)->where('type', 'post.autospam')->count() : 0,
            'warnings' => $user ? AccountInterstitial::where('user_id', $user->id)->where('type', '!=', 'post.autospam')->count() : 0,
        ];
    }

    protected function context(Report $report, User $actor): array
    {
        $isStatus = in_array($report->object_type, ModerationService::STATUS_TYPES, true);
        $status = $isStatus ? AdminPresenter::status((int) $report->object_id) : null;
        $kind = $this->kind($report, $status);
        $profile = ModerationService::resolveReportedProfile($report);
        $user = $profile && $profile->user_id && $profile->domain === null ? User::find($profile->user_id) : null;
        $protected = $this->isProtected($user, $actor);
        $actions = ['dismiss'];

        if (! $protected) {
            if ($status) {
                if (! $status['sensitive']) {
                    $actions[] = 'post.cw';
                }

                if ($status['visibility'] === 'public') {
                    $actions[] = 'post.unlist';
                }

                if (! in_array($status['visibility'], ['private', 'direct'], true)) {
                    $actions[] = 'post.private';
                }

                $actions[] = 'post.delete';
            }

            if ($kind === 'story' && $profile) {
                if (Story::whereProfileId($profile->id)->find($report->object_id)) {
                    $actions[] = 'story.delete';
                }

                if (Story::whereProfileId($profile->id)->whereActive(true)->exists()) {
                    $actions[] = 'story.delete-all';
                }
            }

            if ($profile && ! in_array($profile->status, ['delete', 'deleted'], true) && StaffService::can($actor, 'users.act')) {
                array_push($actions, 'account.cw', 'account.unlist', 'account.private');

                if (config('pixelfed.account_deletion')) {
                    $actions[] = 'account.delete';

                    if ($user && ModerationService::blockAndDeleteError($user, $profile) === null) {
                        array_push($actions, 'account.block-delete', 'account.block-username-delete');
                    }
                }
            }
        }

        return [
            'kind' => $kind,
            'profile' => $profile,
            'user' => $user,
            'account' => $profile ? AdminPresenter::account($profile->id) : null,
            'protected' => $protected,
            'actions' => $actions,
        ];
    }

    protected function remoteContext(RemoteReport $report, User $actor): array
    {
        $profile = $report->account_id ? Profile::find($report->account_id) : null;
        $user = $profile && $profile->user_id && $profile->domain === null ? User::find($profile->user_id) : null;
        $protected = $this->isProtected($user, $actor);
        $hasPosts = count(array_filter((array) ($report->status_ids ?? []))) > 0;
        $actions = ['dismiss'];

        if ($report->instance_id) {
            $actions[] = 'dismiss-domain';
        }

        if ($profile) {
            $actions[] = 'dismiss-account';
        }

        if (! $protected && $profile) {
            if ($hasPosts) {
                array_push($actions, 'post.cw', 'post.unlist', 'post.private', 'post.delete');
            }

            if (StaffService::can($actor, 'users.act')) {
                array_push($actions, 'account.cw', 'account.unlist', 'account.private');

                if ($user && config('pixelfed.account_deletion') && ! in_array($user->status, ['delete', 'deleted'], true)) {
                    $actions[] = 'account.delete';

                    if (ModerationService::blockAndDeleteError($user, $profile) === null) {
                        $actions[] = 'account.block-username-delete';
                    }
                }
            }
        }

        return [
            'profile' => $profile,
            'user' => $user,
            'account' => $profile ? AdminPresenter::account($profile->id) : null,
            'instance' => $this->instance($report),
            'protected' => $protected,
            'actions' => $actions,
        ];
    }

    protected function isProtected(?User $target, User $actor): bool
    {
        if (! $target) {
            return false;
        }

        if ($target->is_admin) {
            return true;
        }

        return ! $actor->is_admin && StaffService::isStaff($target);
    }

    protected function apply(Report $report, string $action, User $actor): array
    {
        $done = match ($action) {
            'dismiss' => ModerationService::statusAction($report, 'ignore', $actor),
            'post.cw' => ModerationService::statusAction($report, 'nsfw', $actor),
            'post.unlist' => ModerationService::statusAction($report, 'unlist', $actor),
            'post.private' => ModerationService::statusAction($report, 'private', $actor),
            'post.delete' => ModerationService::statusAction($report, 'delete', $actor),
            'story.delete' => ModerationService::storyAction($report, 'delete', $actor),
            'story.delete-all' => ModerationService::storyAction($report, 'delete-all', $actor),
            'account.cw' => ModerationService::profileAction($report, 'nsfw', $actor),
            'account.unlist' => ModerationService::profileAction($report, 'unlist', $actor),
            'account.private' => ModerationService::profileAction($report, 'private', $actor),
            'account.delete' => ModerationService::profileAction($report, 'delete', $actor),
            'account.block-delete' => ModerationService::blockAndDeleteReported($report, $actor, false),
            'account.block-username-delete' => ModerationService::blockAndDeleteReported($report, $actor, true),
        };

        if (is_array($done)) {
            return $done;
        }

        return $done ? [] : ['error' => 'This report could not be updated. The reported item may be gone.'];
    }

    protected function profileId(Report $report, ?array $status): ?int
    {
        if ($status && $status['account_id']) {
            return (int) $status['account_id'];
        }

        if (in_array($report->object_type, ModerationService::PROFILE_TYPES, true)) {
            return (int) $report->object_id;
        }

        return $report->reported_profile_id ? (int) $report->reported_profile_id : null;
    }

    protected function instance(RemoteReport $report): ?string
    {
        return $report->uri ? parse_url($report->uri, PHP_URL_HOST) ?: null : null;
    }

    protected function date($value): ?string
    {
        return $value ? now()->parse($value)->toJSON() : null;
    }
}
