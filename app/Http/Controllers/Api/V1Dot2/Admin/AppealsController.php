<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\AccountInterstitial;
use App\Models\AccountSuspensionAppeal;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\AccountSuspensionService;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\ModerationService;
use App\Services\Admin\StaffService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AppealsController extends AdminApiController
{
    public const TYPES = ['post.cw', 'post.unlist', 'post.autospam', 'post.removed'];

    private const PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'appeals');

        $data = $request->validate([
            'status' => 'sometimes|in:open,decided',
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $status = $data['status'] ?? 'open';
        $page = (int) ($data['page'] ?? 1);
        $open = $status === 'open';
        $window = $page * self::PER_PAGE + 1;

        $posts = $this->scoped($status)
            ->when($open, fn ($q) => $q->orderBy('appeal_requested_at'), fn ($q) => $q->orderByDesc('appeal_handled_at'))
            ->limit($window)
            ->get(['id', 'appeal_requested_at', 'appeal_handled_at'])
            ->map(fn (AccountInterstitial $item) => [
                'kind' => 'post',
                'id' => (int) $item->id,
                'at' => $this->timestamp($open ? $item->appeal_requested_at : $item->appeal_handled_at),
            ]);

        $accounts = $this->accountScoped($status)
            ->when($open, fn ($q) => $q->orderBy('created_at'), fn ($q) => $q->orderByDesc('handled_at'))
            ->limit($window)
            ->get(['id', 'created_at', 'handled_at'])
            ->map(fn (AccountSuspensionAppeal $item) => [
                'kind' => 'account',
                'id' => (int) $item->id,
                'at' => $this->timestamp($open ? $item->created_at : $item->handled_at),
            ]);

        $merged = $posts->concat($accounts);
        $merged = ($open ? $merged->sortBy('at') : $merged->sortByDesc('at'))->values();
        $slice = $merged->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE + 1)->values();
        $hasMore = $slice->count() > self::PER_PAGE;
        $slice = $slice->take(self::PER_PAGE);

        $postIds = $slice->where('kind', 'post')->pluck('id')->all();
        $accountIds = $slice->where('kind', 'account')->pluck('id')->all();

        $postItems = AccountInterstitial::query()->with('user')->whereIn('id', $postIds)->get()->keyBy('id');
        $accountItems = AccountSuspensionAppeal::query()->with(['user', 'suspension'])->whereIn('id', $accountIds)->get()->keyBy('id');

        $outcomes = AdminAuditLog::query()
            ->where('target_type', 'appeal')
            ->whereIn('action', ['appeal.approve', 'appeal.dismiss'])
            ->whereIn('target_id', $postIds)
            ->orderBy('id')
            ->get(['action', 'target_id'])
            ->mapWithKeys(fn (AdminAuditLog $log) => [$log->target_id => $log->action === 'appeal.approve' ? 'approved' : 'dismissed']);

        $canLift = StaffService::can($actor, 'users.act');

        $items = $slice
            ->map(function (array $key) use ($postItems, $accountItems, $outcomes, $canLift) {
                if ($key['kind'] === 'post') {
                    $item = $postItems->get($key['id']);

                    return $item ? $this->present($item, $outcomes[$item->id] ?? null) : null;
                }

                $item = $accountItems->get($key['id']);

                return $item ? $this->presentAccount($item, $canLift) : null;
            })
            ->filter()
            ->values()
            ->all();

        $month = now()->subDays(30);

        return $this->json([
            'data' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => [
                'open' => $this->scoped('open')->count() + $this->accountScoped('open')->count(),
                'decided_month' => $this->scoped('decided')->where('appeal_handled_at', '>=', $month)->count()
                    + $this->accountScoped('decided')->where('handled_at', '>=', $month)->count(),
                'overturned_month' => AdminAuditLog::where('action', 'appeal.approve')->where('created_at', '>=', $month)->count(),
            ],
        ]);
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'appeals', true);

        $data = $request->validate([
            'action' => 'required|in:approve,dismiss',
        ]);

        $appeal = AccountInterstitial::query()
            ->whereNotNull('appeal_requested_at')
            ->whereNull('appeal_handled_at')
            ->with('user')
            ->findOrFail((int) $id);

        if ($data['action'] === 'approve' && ! $this->canApprove($appeal)) {
            return $this->json(['error' => 'This decision cannot be reversed from here.'], 422);
        }

        ModerationService::appealAction($appeal, $data['action'], $actor);
        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'appeal.'.$data['action'], 'appeal', $appeal->id, array_filter([
            'type' => $appeal->type,
            'account' => $appeal->user?->username,
            'status_id' => $appeal->item_id ? (string) $appeal->item_id : null,
        ]));

        return $this->json([
            'ok' => true,
            'outcome' => $data['action'] === 'approve' ? 'approved' : 'dismissed',
        ]);
    }

    public function accountAction(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'appeals', true);

        $data = $request->validate([
            'action' => 'required|in:approve,dismiss',
        ]);

        $appeal = AccountSuspensionAppeal::query()
            ->where('status', AccountSuspensionAppeal::OPEN)
            ->with(['user', 'suspension'])
            ->findOrFail((int) $id);

        if ($data['action'] === 'approve' && ! StaffService::can($actor, 'users.act')) {
            return $this->json(['error' => 'Only staff who can act on accounts can lift a suspension.'], 403);
        }

        if ($error = AccountSuspensionService::decide($appeal, $data['action'], $actor)) {
            return $this->json(['error' => $error], 422);
        }

        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'appeal.'.$data['action'], 'suspension_appeal', $appeal->id, array_filter([
            'type' => 'account.suspended',
            'account' => $appeal->user?->username,
            'user_id' => $appeal->user_id ? (string) $appeal->user_id : null,
        ]));

        return $this->json([
            'ok' => true,
            'outcome' => $data['action'] === 'approve' ? 'approved' : 'dismissed',
        ]);
    }

    protected function accountScoped(string $status): Builder
    {
        return AccountSuspensionAppeal::query()->when(
            $status === 'open',
            fn ($q) => $q->where('status', AccountSuspensionAppeal::OPEN),
            fn ($q) => $q->whereIn('status', [AccountSuspensionAppeal::APPROVED, AccountSuspensionAppeal::DISMISSED])
        );
    }

    protected function timestamp(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return Carbon::parse($value)->getTimestamp();
    }

    protected function presentAccount(AccountSuspensionAppeal $item, bool $canLift): array
    {
        $user = $item->user;
        $suspension = $item->suspension;
        $actor = $suspension?->actor_id ? User::query()->find($suspension->actor_id) : null;
        $earlier = AccountSuspensionAppeal::query()->where('user_id', $item->user_id)->where('id', '<', $item->id)->count();

        return [
            'id' => 'a'.$item->id,
            'kind' => 'account',
            'type' => 'account.suspended',
            'decided_at' => $suspension?->created_at?->toJSON(),
            'appealed_at' => $item->created_at?->toJSON(),
            'handled_at' => $item->handled_at?->toJSON(),
            'message' => AdminPresenter::text($item->message, 1000),
            'status' => null,
            'text' => $suspension?->reason,
            'url' => null,
            'gone' => false,
            'account' => AdminPresenter::account($user?->profile_id ? (int) $user->profile_id : null),
            'member_since' => $user?->created_at?->toJSON(),
            'history' => [
                'decisions' => $user ? AccountInterstitial::query()->where('user_id', $user->id)->count() : 0,
                'appeals' => $earlier,
            ],
            'outcome' => match ($item->status) {
                AccountSuspensionAppeal::APPROVED => 'approved',
                AccountSuspensionAppeal::DISMISSED => 'dismissed',
                default => null,
            },
            'can_approve' => $item->status === AccountSuspensionAppeal::OPEN && $canLift,
            'suspension' => [
                'user_id' => $user ? (string) $user->id : null,
                'reason' => $suspension?->reason,
                'by' => $actor ? (AdminPresenter::account($actor->profile_id)['acct'] ?? null) : null,
                'ends_at' => $suspension?->ends_at?->toJSON(),
            ],
        ];
    }

    protected function scoped(string $status): Builder
    {
        return AccountInterstitial::query()
            ->whereNotNull('appeal_requested_at')
            ->when($status === 'open', fn ($q) => $q->whereNull('appeal_handled_at'), fn ($q) => $q->whereNotNull('appeal_handled_at'));
    }

    protected function canApprove(AccountInterstitial $appeal): bool
    {
        return in_array($appeal->type, ['post.cw', 'post.unlist', 'post.autospam'], true) && $appeal->status !== null;
    }

    protected function present(AccountInterstitial $item, ?string $outcome): array
    {
        $meta = json_decode((string) $item->meta, true) ?: [];
        $status = AdminPresenter::status($item->item_id ? (int) $item->item_id : null);
        $user = $item->user;
        $others = $user
            ? AccountInterstitial::query()->where('user_id', $user->id)->where('id', '!=', $item->id)
            : null;

        return [
            'id' => (string) $item->id,
            'kind' => 'post',
            'type' => $item->type,
            'decided_at' => $item->created_at?->toJSON(),
            'appealed_at' => $item->appeal_requested_at?->toJSON(),
            'handled_at' => $item->appeal_handled_at ? now()->parse($item->appeal_handled_at)->toJSON() : null,
            'message' => AdminPresenter::text($item->appeal_message, 1000),
            'status' => $status,
            'text' => $status['text'] ?? AdminPresenter::text($meta['caption'] ?? null, 2000),
            'url' => $status['url'] ?? ($meta['url'] ?? null),
            'gone' => $status === null,
            'account' => AdminPresenter::account($user?->profile_id ? (int) $user->profile_id : null),
            'member_since' => $user?->created_at?->toJSON(),
            'history' => [
                'decisions' => $others ? (clone $others)->count() : 0,
                'appeals' => $others ? (clone $others)->whereNotNull('appeal_requested_at')->count() : 0,
            ],
            'outcome' => $outcome,
            'can_approve' => $item->appeal_handled_at === null && $this->canApprove($item),
        ];
    }
}
