<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Http\Controllers\Controller;
use App\Models\ReplyApproval;
use App\Models\Status;
use App\Services\BookmarkService;
use App\Services\CircleService;
use App\Services\Federation\FederationPolicy;
use App\Services\Federation\GatedRemoteService;
use App\Services\Federation\ReplyBackfillService;
use App\Services\GatedConversationService;
use App\Services\LikeService;
use App\Services\PublicContentService;
use App\Services\ReblogService;
use App\Services\ReplyApprovalService;
use App\Services\StatusService;
use App\Services\UserFilterService;
use App\Support\CursorToken;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatusCommentsController extends Controller
{
    use ViewsStatuses;

    private const SCAN = 50;

    private const MAX_PASSES = 4;

    private const CURSOR_TTL = 3600;

    public function index(Request $request, string $id): JsonResponse
    {
        $this->validate($request, [
            'sort' => 'sometimes|in:oldest,newest,popular',
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|nullable|string|max:1000',
        ]);

        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $pid = $viewer ? (int) $viewer->profile_id : null;
        $parent = ($pid ? $this->viewableStatus($id, $pid) : PublicContentService::status($id))
            ?? GatedConversationService::viewableComment($id, $pid)
            ?? CircleService::viewable($id, $pid);

        abort_if($parent === null, 404, 'Record not found');

        $sort = (string) $request->input('sort', 'oldest');
        $limit = (int) $request->input('limit', 20);
        $ctx = hash('sha256', implode('|', ['status-comments', $parent['id'], $sort, $pid ?? 'guest']));
        $boundary = $request->filled('cursor')
            ? CursorToken::decode((string) $request->input('cursor'), $ctx)['cursor']
            : null;

        [$data, $next] = $this->collect($parent, $sort, $limit, $boundary, $pid);

        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $next !== null ? CursorToken::encode($next, $ctx, 0, self::CURSOR_TTL) : null,
                'backfill' => $boundary === null ? $this->backfill($parent, $pid) : null,
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function backfillState(Request $request, string $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $parent = $viewer ? $this->viewableStatus($id, (int) $viewer->profile_id) : PublicContentService::status($id);

        abort_if($parent === null, 404, 'Record not found');

        return response()->json(['backfill' => $this->backfill($parent, null)], 200, [], JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $parent
     * @return array{state: string, host: string, checked_at: string|null, found: int}|null
     */
    private function backfill(array $parent, ?int $viewerId): ?array
    {
        if (($parent['local'] ?? false) && empty($parent['in_reply_to_id'])) {
            return null;
        }

        if (! ReplyBackfillService::enabled()) {
            return null;
        }

        $status = Status::query()->find($parent['id']);

        if (! $status || GatedConversationService::isGated($status)) {
            return null;
        }

        return $viewerId !== null ? ReplyBackfillService::queue($status, $viewerId) : ReplyBackfillService::meta($status);
    }

    /**
     * @param  array<string, mixed>  $parent
     * @return array{0: array<int, array<string, mixed>>, 1: string|null}
     */
    private function collect(array $parent, string $sort, int $limit, ?string $boundary, ?int $pid): array
    {
        $filters = $pid ? array_map('intval', UserFilterService::filters($pid)) : [];
        $domains = $pid ? UserFilterService::domainBlocks($pid) : [];
        $banned = FederationPolicy::bannedDomains();
        $federates = FederationPolicy::statusGate();
        $scopes = $pid ? ['public', 'unlisted', 'private'] : ['public', 'unlisted'];

        if (GatedConversationService::isProtected($parent['id']) || GatedConversationService::comment($parent['id']) !== null) {
            $scopes = [GatedConversationService::SCOPE];
            GatedRemoteService::touch($parent['id']);
        }

        $data = [];

        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $query = DB::table('statuses')
                ->select(['id', 'profile_id', 'scope', 'local', 'likes_count'])
                ->where('in_reply_to_id', $parent['id'])
                ->whereNull('deleted_at')
                ->whereIn('scope', $scopes)
                ->when($filters, fn (Builder $q) => $q->whereNotIn('profile_id', $filters));

            $rows = $this->ordered($query, $sort, $boundary)->limit(self::SCAN)->get()->values();
            $pending = ReplyApprovalService::pendingAmong($rows->pluck('id')->map(fn ($id) => (int) $id)->all());

            foreach ($rows as $index => $row) {
                $boundary = $this->boundaryOf($sort, $row);

                if ($row->scope === GatedConversationService::SCOPE) {
                    $comment = GatedConversationService::listable($row->id, $pid) ? $this->presentGated($row, $pid, $domains, $banned) : null;
                } else {
                    $waiting = in_array((int) $row->id, $pending, true);
                    $comment = $waiting && (int) $row->profile_id !== $pid ? null : $this->present($row, $parent, $pid, $domains, $banned, $federates);

                    if ($comment !== null && $waiting) {
                        $comment['approval'] = ReplyApproval::STATE_PENDING;
                    }
                }

                if ($comment === null) {
                    continue;
                }

                $data[] = $comment;

                if (count($data) >= $limit) {
                    $more = $index < $rows->count() - 1 || $rows->count() >= self::SCAN;

                    return [$data, $more ? $boundary : null];
                }
            }

            if ($rows->count() < self::SCAN) {
                return [$data, null];
            }
        }

        return [$data, $boundary];
    }

    private function ordered(Builder $query, string $sort, ?string $boundary): Builder
    {
        if ($sort === 'popular') {
            if ($boundary !== null) {
                [$likes, $id] = $this->parsePopular($boundary);
                $query->where(function (Builder $q) use ($likes, $id) {
                    $q->where('likes_count', '<', $likes)
                        ->orWhere(fn (Builder $q) => $q->where('likes_count', $likes)->where('id', '<', $id));
                });
            }

            return $query->orderByDesc('likes_count')->orderByDesc('id');
        }

        if ($boundary !== null) {
            abort_unless(ctype_digit($boundary), 400, 'Invalid cursor.');
            $query->where('id', $sort === 'newest' ? '<' : '>', (int) $boundary);
        }

        return $sort === 'newest' ? $query->orderByDesc('id') : $query->orderBy('id');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parsePopular(string $boundary): array
    {
        $parts = explode(':', $boundary);

        abort_unless(count($parts) === 2 && ctype_digit($parts[0]) && ctype_digit($parts[1]), 400, 'Invalid cursor.');

        return [(int) $parts[0], (int) $parts[1]];
    }

    private function boundaryOf(string $sort, object $row): string
    {
        return $sort === 'popular'
            ? ((int) $row->likes_count).':'.$row->id
            : (string) $row->id;
    }

    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $banned
     * @return array<string, mixed>|null
     */
    private function presentGated(object $row, ?int $pid, array $domains, array $banned): ?array
    {
        $status = GatedConversationService::viewableComment($row->id, $pid);

        if (! is_array($status) || ! isset($status['id'], $status['account']['id'])) {
            return null;
        }

        $host = parse_url((string) ($status['account']['url'] ?? ''), PHP_URL_HOST);

        if ($host && (in_array($host, $banned, true) || in_array($host, $domains, true))) {
            return null;
        }

        if ($pid !== null) {
            $status['favourited'] = (bool) LikeService::liked($pid, $status['id']);
            $status['reblogged'] = false;
            $status['bookmarked'] = (bool) BookmarkService::get($pid, $status['id']);
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $parent
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $banned
     * @return array<string, mixed>|null
     */
    private function present(object $row, array $parent, ?int $pid, array $domains, array $banned, Closure $federates): ?array
    {
        if ($pid === null) {
            return PublicContentService::status($row->id);
        }

        $visible = StatusService::isReplyVisibleTo(
            $row->profile_id,
            $row->scope,
            $row->local,
            $parent['account']['id'],
            $parent['visibility'],
            $pid
        );

        if (! $visible) {
            return null;
        }

        $status = StatusService::get($row->id, false);

        if (! is_array($status) || ! isset($status['id'], $status['account']['id'])) {
            return null;
        }

        $host = parse_url((string) ($status['account']['url'] ?? ''), PHP_URL_HOST);

        if ($host && (in_array($host, $banned, true) || in_array($host, $domains, true))) {
            return null;
        }

        if (! $federates($status)) {
            return null;
        }

        $status['favourited'] = (bool) LikeService::liked($pid, $status['id']);
        $status['reblogged'] = (bool) ReblogService::get($pid, $status['id']);
        $status['bookmarked'] = (bool) BookmarkService::get($pid, $status['id']);

        return $status;
    }
}
