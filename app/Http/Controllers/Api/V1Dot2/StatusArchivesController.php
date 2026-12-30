<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\User;
use App\Services\AccountService;
use App\Services\StatusArchiveService;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatusArchivesController extends Controller
{
    private const DEFAULT_LIMIT = 24;

    private const MAX_LIMIT = 40;

    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:'.self::MAX_LIMIT,
            'max_id' => 'sometimes|integer|min:1',
        ]);

        $pid = (int) $user->profile_id;
        $limit = (int) $request->input('limit', self::DEFAULT_LIMIT);

        $statuses = Status::whereProfileId($pid)
            ->whereScope('archived')
            ->whereNull('reblog_of_id')
            ->when($request->filled('max_id'), fn ($query) => $query->where('id', '<', (int) $request->input('max_id')))
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $more = $statuses->count() > $limit;
        $statuses = $statuses->take($limit)->values();

        $archivedAt = StatusArchived::whereIn('status_id', $statuses->pluck('id')->all())
            ->get(['status_id', 'created_at'])
            ->mapWithKeys(fn (StatusArchived $row) => [(int) $row->status_id => $row->created_at?->toIso8601String()]);

        $data = $statuses
            ->map(fn (Status $status) => StatusArchiveService::present($status, $pid, $archivedAt->get((int) $status->id)))
            ->all();

        $headers = [];

        if ($more && $statuses->isNotEmpty()) {
            $next = url('/api/v1.2/archives').'?'.http_build_query(['limit' => $limit, 'max_id' => (string) $statuses->last()->id]);
            $headers['Link'] = '<'.$next.'>; rel="next"';
        }

        return response()->json($data, 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $pid = (int) $user->profile_id;

        $status = $this->own($id, $pid);

        if ($status->scope !== 'archived') {
            abort_unless(StatusArchiveService::archivable($status), 422, 'This post cannot be archived.');
            StatusArchiveService::archive($status);
        }

        AccountService::setLastActive($user->id);

        return response()->json(StatusArchiveService::present($status->fresh(), $pid));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $pid = (int) $user->profile_id;

        $status = StatusArchiveService::unarchive($this->own($id, $pid));

        AccountService::setLastActive($user->id);

        $res = StatusService::get($status->id, false);

        abort_unless(is_array($res), 404);

        return response()->json(array_merge($res, StatusArchiveService::flags($status, $pid)));
    }

    private function viewer(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    private function own(string $id, int $pid): Status
    {
        $status = Status::whereProfileId($pid)
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->find($id);

        abort_unless($status !== null, 404, 'Record not found');

        return $status;
    }
}
