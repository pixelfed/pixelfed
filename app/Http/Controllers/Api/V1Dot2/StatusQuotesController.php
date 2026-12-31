<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\ApiV1Controller;
use App\Http\Controllers\Api\V1Dot2\Concerns\ViewsStatuses;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\QuotePost;
use App\Models\Status;
use App\Services\Federation\GatedInteractionService;
use App\Services\GatedConversationService;
use App\Services\PublicContentService;
use App\Services\QuotePostService;
use App\Services\StatusService;
use App\Services\UserFilterService;
use App\Support\CursorToken;
use App\Util\Media\License;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StatusQuotesController extends Controller
{
    use ViewsStatuses;

    private const SCAN = 60;

    private const PASSES = 4;

    private const CURSOR_TTL = 3600;

    public function store(Request $request): mixed
    {
        abort_if(! $request->user() || ! $request->user()->token(), 403);
        abort_unless($request->user()->tokenCan('write'), 403);

        $this->validate($request, [
            'quoted_status_id' => 'sometimes|nullable|integer|min:1',
            'license' => ['sometimes', 'nullable', 'integer', Rule::in(License::keys())],
        ]);

        if ($request->filled('quoted_status_id')) {
            abort_if($request->filled('in_reply_to_id'), 422, 'Replies can\'t quote other posts.');

            $profile = $request->user()->profile;
            $quoted = Status::query()->find((int) $request->input('quoted_status_id'));

            abort_unless($quoted && $profile && StatusService::isVisibleTo($quoted->profile_id, $quoted->scope, $profile->id), 404, 'Record not found');
            abort_if(StatusService::behindPrivateAccount(StatusService::get($quoted->id, false) ?? [], (int) $profile->id), 404, 'Record not found');
            if (GatedConversationService::isGated($quoted)) {
                abort_unless(GatedInteractionService::selfInteraction($quoted, (int) $profile->id), 422, 'Only the author can quote this protected post.');
            }
            abort_if(QuotePostService::decision($quoted, $profile) === QuotePostService::DENIED, 403, 'You can\'t quote this post.');

            $request->attributes->set('pf_quote_target', $quoted);
        }

        $this->applyLicense($request);

        return app(ApiV1Controller::class)->statusCreate($request);
    }

    private function applyLicense(Request $request): void
    {
        $ids = array_filter((array) $request->input('media_ids'), 'is_numeric');

        if (! $request->filled('license') || $ids === []) {
            return;
        }

        $license = (int) $request->input('license');

        Media::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('status_id')
            ->whereNull('provider')
            ->notInDirectMessage()
            ->whereIn('id', $ids)
            ->update(['license' => $license === License::RESERVED ? null : $license]);
    }

    public function approval(Request $request, string $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $pid = $viewer ? (int) $viewer->profile_id : null;
        $entity = $pid ? $this->viewableStatus($id, $pid) : PublicContentService::status($id);

        abort_if($entity === null, 404, 'Record not found');

        $status = Status::query()->find((int) $entity['id']);

        abort_if($status === null, 404, 'Record not found');

        return response()->json(QuotePostService::approval($status, $viewer?->profile), 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|nullable|string|max:1000',
        ]);

        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $pid = $viewer ? (int) $viewer->profile_id : null;
        $status = $pid ? $this->viewableStatus($id, $pid) : PublicContentService::status($id);

        abort_if($status === null, 404, 'Record not found');

        $limit = (int) $request->input('limit', 20);
        $ctx = hash('sha256', implode('|', ['status-quotes', $status['id'], $pid ?? 'guest']));
        $boundary = null;

        if ($request->filled('cursor')) {
            $decoded = (string) CursorToken::decode((string) $request->input('cursor'), $ctx)['cursor'];
            abort_unless(ctype_digit($decoded), 400, 'Invalid cursor.');
            $boundary = (int) $decoded;
        }

        $filters = $pid ? array_map('intval', UserFilterService::filters($pid)) : [];
        $data = [];
        $next = null;

        for ($pass = 0; $pass < self::PASSES; $pass++) {
            $rows = QuotePost::query()
                ->where('quoted_status_id', (int) $status['id'])
                ->where('state', QuotePost::STATE_ACCEPTED)
                ->when($boundary !== null, fn ($query) => $query->where('id', '<', $boundary))
                ->when($filters !== [], fn ($query) => $query->whereNotIn('profile_id', $filters))
                ->orderByDesc('id')
                ->limit(self::SCAN)
                ->get(['id', 'status_id']);

            $found = [];

            foreach ($this->statuses($rows->pluck('status_id')->all(), $pid) as $item) {
                $found[(int) $item['id']] = $item;
            }

            foreach ($rows as $index => $row) {
                $boundary = (int) $row->id;
                $quote = $found[(int) $row->status_id] ?? null;

                if (! $quote || ! $this->visible($quote, $pid)) {
                    continue;
                }

                $data[] = QuotePostService::decorate($quote, $pid);

                if (count($data) >= $limit) {
                    $next = $index < $rows->count() - 1 || $rows->count() >= self::SCAN ? $boundary : null;

                    break 2;
                }
            }

            $next = $rows->count() < self::SCAN ? null : $boundary;

            if ($next === null) {
                break;
            }
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $next !== null ? CursorToken::encode((string) $next, $ctx, 0, self::CURSOR_TTL) : null,
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function visible(array $status, ?int $pid): bool
    {
        $visibility = (string) ($status['visibility'] ?? '');

        if (in_array($visibility, ['public', 'unlisted'], true)) {
            return true;
        }

        return $pid !== null && StatusService::isVisibleTo((int) $status['account']['id'], $visibility, $pid);
    }
}
