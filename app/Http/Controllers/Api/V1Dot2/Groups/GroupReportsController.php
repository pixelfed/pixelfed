<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\User;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPostService;
use App\Services\Groups\GroupRemoteService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GroupReportsController extends GroupsApiController
{
    const TYPES = [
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

    const ITEMS = [
        'post' => GroupPost::class,
        'comment' => GroupComment::class,
    ];

    public function store(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->interactable($id, $user);
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'item_type' => 'required|in:post,comment',
            'item_id' => 'required|integer|min:1',
            'type' => 'required|in:'.implode(',', self::TYPES),
            'comment' => 'sometimes|nullable|string|max:'.GroupReport::NOTE_LENGTH,
        ]);

        $note = trim((string) $request->input('comment', ''));
        $note = $note !== '' ? $note : null;

        $itemType = self::ITEMS[$request->input('item_type')];
        $item = $itemType::whereGroupId($group->id)->find($request->input('item_id'));

        abort_unless($item, 422, 'That content is no longer available.');
        abort_if((int) $item->profile_id === $pid, 422, 'You cannot report your own content.');
        abort_if(
            GroupReport::whereGroupId($group->id)
                ->whereProfileId($pid)
                ->whereItemType($itemType)
                ->whereItemId((string) $item->id)
                ->exists(),
            422,
            'You already reported this.'
        );

        $report = new GroupReport;
        $report->group_id = $group->id;
        $report->profile_id = $pid;
        $report->type = $request->input('type');
        $report->item_type = $itemType;
        $report->item_id = (string) $item->id;
        $report->open = true;
        $report->save();

        $forwarded = GroupRemoteService::report($group, $user->profile, $item, GroupReport::summary($report->type, $note));

        $metadata = array_filter([
            'comment' => $note,
            'forwarded_to' => $forwarded ? $group->domain : null,
            'forwarded_activity_id' => $forwarded['id'] ?? null,
        ]);

        if ($metadata !== []) {
            $report->metadata = (string) json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $report->save();
        }

        GroupNotificationService::reported($group, $pid);

        GroupService::log(
            $group->id,
            $pid,
            'group:report:create',
            [
                'type' => $report->type,
                'report_id' => $report->id,
                'profile_id' => (string) $item->profile_id,
            ],
            GroupReport::class,
            $report->id
        );

        return response()->json([
            'id' => (string) $report->id,
            'reported' => true,
            'forwarded_to' => $forwarded ? $group->domain : null,
        ], 201);
    }

    public function index(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->moderated($id, $user);

        $this->validatePage($request, [
            'scope' => 'sometimes|in:open,closed',
        ]);

        $open = $request->input('scope', 'open') === 'open';
        $limit = $this->limit($request, 20);
        $page = max(1, (int) $request->input('cursor', 1));

        $rows = GroupReport::whereGroupId($group->id)
            ->whereOpen($open)
            ->selectRaw('item_type, item_id, max(id) as latest_id, count(*) as total, max(created_at) as latest_at')
            ->groupBy('item_type', 'item_id')
            ->orderByDesc('latest_id')
            ->forPage($page, $limit + 1)
            ->get();

        $data = $rows->take($limit)
            ->map(fn ($row) => $this->present($group, $row, (int) $user->profile_id))
            ->values()
            ->all();

        return $this->respond($data, $rows->count() > $limit ? (string) ($page + 1) : null);
    }

    public function action(Request $request, $id, $reportId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->moderated($id, $user);

        $this->validate($request, [
            'action' => 'required|in:dismiss,delete,sensitive',
        ]);

        $report = GroupReport::whereGroupId($group->id)->find($reportId);
        abort_unless($report, 404, 'Record not found');

        $action = $request->input('action');
        $pid = (int) $user->profile_id;
        $item = in_array($report->item_type, self::ITEMS, true)
            ? $report->item_type::whereGroupId($group->id)->find($report->item_id)
            : null;

        $reason = $action === 'delete' ? GroupNotificationService::reportReason($group, (string) $report->item_type, $report->item_id) : null;

        if ($action === 'delete' && $item instanceof GroupPost) {
            GroupContentService::deletePost($group, $item, $pid, $reason);
        } elseif ($action === 'delete' && $item instanceof GroupComment) {
            GroupContentService::deleteComment($group, $item, $pid, $reason);
        } elseif ($action === 'sensitive') {
            abort_unless($item instanceof GroupPost, 422, 'Only posts can be marked sensitive.');
            $item->is_nsfw = true;
            $item->saveQuietly();
            GroupPostService::del($group->id, $item->id);
        }

        GroupContentService::closeReports($group, $report->item_type, $report->item_id);

        GroupService::log(
            $group->id,
            $pid,
            'group:report:resolved',
            [
                'action' => $action,
                'report_id' => $report->id,
                'profile_id' => $item ? (string) $item->profile_id : null,
            ],
            GroupReport::class,
            $report->id
        );

        return response()->json(['id' => (string) $report->id, 'action' => $action, 'open' => false]);
    }

    protected function moderated($id, User $user): Group
    {
        $group = $this->viewable($id, $user);

        abort_unless($this->canModerate($group, $user), 403, 'Only group admins and moderators can review reports.');

        return $group;
    }

    protected function present(Group $group, $row, int $pid): array
    {
        $reports = GroupReport::whereGroupId($group->id)
            ->whereItemType($row->item_type)
            ->whereItemId($row->item_id)
            ->get(['type', 'metadata']);

        $notes = $reports
            ->map(fn ($report) => is_string($report->metadata) ? json_decode($report->metadata, true) : $report->metadata)
            ->filter(fn ($meta) => is_array($meta) && is_string($meta['comment'] ?? null) && $meta['comment'] !== '')
            ->map(fn (array $meta) => ['domain' => is_string($meta['domain'] ?? null) ? $meta['domain'] : null, 'text' => $meta['comment']])
            ->take(5)
            ->values()
            ->all();

        $reasons = $reports
            ->pluck('type')
            ->countBy()
            ->sortDesc()
            ->map(fn ($count, $type) => ['type' => $type, 'count' => $count])
            ->values()
            ->all();

        $kind = array_search($row->item_type, self::ITEMS, true) ?: 'post';
        $post = null;
        $comment = null;

        if ($kind === 'post') {
            $model = GroupPost::whereGroupId($group->id)->find($row->item_id);
            $post = $model ? (GroupApiService::posts([$model], $pid)[0] ?? null) : null;
        } else {
            $model = GroupComment::whereGroupId($group->id)->find($row->item_id);
            $comment = $model ? GroupApiService::comment($model, false) : null;
        }

        return [
            'id' => (string) $row->getAttribute('latest_id'),
            'item_type' => $kind,
            'item_id' => (string) $row->item_id,
            'total' => (int) $row->getAttribute('total'),
            'reasons' => $reasons,
            'notes' => $notes,
            'latest_at' => $row->getAttribute('latest_at') ? Carbon::parse($row->getAttribute('latest_at'))->toAtomString() : null,
            'post' => $post,
            'comment' => $comment,
        ];
    }
}
