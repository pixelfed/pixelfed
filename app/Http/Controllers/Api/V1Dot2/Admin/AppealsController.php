<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\AccountInterstitial;
use App\Models\AdminAuditLog;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\ModerationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppealsController extends AdminApiController
{
    public const TYPES = ['post.cw', 'post.unlist', 'post.autospam', 'post.removed'];

    private const PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'appeals');

        $data = $request->validate([
            'status' => 'sometimes|in:open,decided',
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $status = $data['status'] ?? 'open';
        $page = (int) ($data['page'] ?? 1);

        $items = $this->scoped($status)
            ->with('user')
            ->when($status === 'open', fn ($q) => $q->orderBy('appeal_requested_at'), fn ($q) => $q->orderByDesc('appeal_handled_at'))
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $items->count() > self::PER_PAGE;
        $items = $items->take(self::PER_PAGE);

        $outcomes = AdminAuditLog::query()
            ->where('target_type', 'appeal')
            ->whereIn('action', ['appeal.approve', 'appeal.dismiss'])
            ->whereIn('target_id', $items->pluck('id'))
            ->orderBy('id')
            ->get(['action', 'target_id'])
            ->mapWithKeys(fn (AdminAuditLog $log) => [$log->target_id => $log->action === 'appeal.approve' ? 'approved' : 'dismissed']);

        $month = now()->subDays(30);

        return $this->json([
            'data' => $items->map(fn (AccountInterstitial $item) => $this->present($item, $outcomes[$item->id] ?? null))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => [
                'open' => $this->scoped('open')->count(),
                'decided_month' => $this->scoped('decided')->where('appeal_handled_at', '>=', $month)->count(),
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
