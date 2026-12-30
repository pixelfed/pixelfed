<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\GatedConversationService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProtectedCommentsController extends Controller
{
    private const DEFAULT_LIMIT = 20;

    private const MAX_LIMIT = 40;

    public function settings(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        abort_unless(StatusService::get($id, false, false, $pid) ?? CircleService::viewable($id, $pid), 404, 'Record not found');

        $conversation = GatedConversationService::get($id);

        abort_unless((bool) $conversation, 404, 'This post does not have protected comments.');

        return $this->json($this->settingsPayload($conversation, $user->profile));
    }

    public function updateSettings(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'policy' => 'sometimes|string|in:'.implode(',', GatedConversationService::SETTABLE_POLICIES),
            'locked' => 'sometimes|boolean',
            'hide_new_accounts' => 'sometimes|boolean',
        ]);

        $conversation = $this->owned($id, (int) $user->profile_id);

        GatedConversationService::updateSettings($conversation, array_filter([
            'policy' => $request->input('policy'),
            'locked' => $request->has('locked') ? $request->boolean('locked') : null,
            'hide_new_accounts' => $request->has('hide_new_accounts') ? $request->boolean('hide_new_accounts') : null,
        ], fn ($value) => $value !== null));

        return $this->json($this->settingsPayload(GatedConversationService::get($id), $user->profile));
    }

    public function requests(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:'.self::MAX_LIMIT,
            'max_id' => 'sometimes|integer|min:1',
        ]);

        $conversation = $this->owned($id, $pid);
        $limit = (int) $request->input('limit', self::DEFAULT_LIMIT);

        $rows = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('state', GatedComment::STATE_PENDING)
            ->whereNotNull('verified_at')
            ->when($request->filled('max_id'), fn ($query) => $query->where('id', '<', (int) $request->input('max_id')))
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $more = $rows->count() > $limit;
        $rows = $rows->take($limit)->values();

        $data = $rows
            ->map(fn (GatedComment $gated) => [
                'id' => (string) $gated->id,
                'comment_revision' => $gated->comment_revision,
                'created_at' => $gated->created_at?->toIso8601String(),
                'status' => GatedConversationService::viewableComment((int) $gated->status_id, $pid),
            ])
            ->filter(fn (array $item) => $item['status'] !== null)
            ->values()
            ->all();

        $headers = [];

        if ($more && $rows->isNotEmpty()) {
            $next = url("/api/v1.2/statuses/{$id}/comment-requests").'?'.http_build_query(['limit' => $limit, 'max_id' => (string) $rows->last()->id]);
            $headers['Link'] = '<'.$next.'>; rel="next"';
        }

        return $this->json($data, $headers);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $gated = $this->ownedRequest($id, (int) $user->profile_id);

        $this->validate($request, ['comment_revision' => 'required|integer|min:1']);
        abort_unless($request->integer('comment_revision') === $gated->comment_revision
            && GatedConversationService::approve($gated, $user->profile), 409, 'This request changed. Refresh and review it again.');

        return $this->json($this->requestState($gated->fresh()));
    }

    public function decline(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $gated = $this->ownedRequest($id, (int) $user->profile_id);

        $this->validate($request, ['comment_revision' => 'required|integer|min:1']);
        abort_unless($request->integer('comment_revision') === $gated->comment_revision
            && GatedConversationService::decline($gated, $user->profile), 409, 'This request changed. Refresh and review it again.');

        return $this->json($this->requestState($gated->fresh()));
    }

    public function remove(Request $request, string $id, string $commentId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $conversation = $this->owned($id, (int) $user->profile_id);

        $gated = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('status_id', $commentId)
            ->firstOrFail();

        abort_unless(GatedConversationService::remove($gated, $user->profile), 422, 'This comment was already handled.');

        return $this->json($this->requestState($gated->fresh()));
    }

    public function blocks(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'status_id' => 'sometimes|integer|min:1',
        ]);

        $conversation = $request->filled('status_id') ? $this->owned((string) $request->input('status_id'), $pid) : null;

        $data = GatedBlock::query()
            ->where('owner_profile_id', $pid)
            ->when($conversation, fn ($query) => $query->where('conversation_id', $conversation->id))
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(fn (GatedBlock $block) => $this->presentBlock($block))
            ->all();

        return $this->json($data);
    }

    public function storeBlock(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $pid = (int) $user->profile_id;

        $this->validate($request, [
            'account_id' => 'required_without:domain|integer|min:1',
            'domain' => 'required_without:account_id|string|max:255',
            'status_id' => 'sometimes|integer|min:1',
        ]);

        $target = null;
        $domain = null;

        if ($request->filled('account_id')) {
            $target = Profile::query()->findOrFail((int) $request->input('account_id'));
            abort_if((int) $target->id === $pid, 422, 'You can\'t block yourself.');
        } else {
            $domain = strtolower(trim((string) $request->input('domain')));
            abort_unless(filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && str_contains($domain, '.'), 422, 'That doesn\'t look like a server.');
            abort_if(Helpers::isLocalDomain($domain), 422, 'You can\'t block your own server.');
        }

        $conversation = $request->filled('status_id') ? $this->owned((string) $request->input('status_id'), $pid) : null;

        $block = GatedConversationService::block($user->profile, $conversation, $target, $domain);

        return $this->json($this->presentBlock($block));
    }

    public function destroyBlock(Request $request, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $block = GatedBlock::query()
            ->where('owner_profile_id', (int) $user->profile_id)
            ->findOrFail($id);

        $block->delete();

        return $this->json(['id' => (string) $id, 'deleted' => true]);
    }

    public function reach(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        return $this->json(GatedConversationService::reach($user->profile));
    }

    private function settingsPayload(array $conversation, Profile $profile): array
    {
        $payload = [
            'policy' => $conversation['policy'],
            'locked' => $conversation['locked'],
            'comments_count' => $conversation['comments_count'],
            'can_comment' => GatedConversationService::canComment($conversation, $profile),
        ];

        if ($conversation['profile_id'] === (int) $profile->id) {
            $payload['hide_new_accounts'] = $conversation['hide_new_accounts'];
            $payload['pending_count'] = GatedConversationService::pendingCount($conversation['id']);
        }

        return $payload;
    }

    private function requestState(GatedComment $gated): array
    {
        return [
            'id' => (string) $gated->id,
            'status_id' => (string) $gated->status_id,
            'state' => $gated->stateName(),
        ];
    }

    private function presentBlock(GatedBlock $block): array
    {
        $conversation = $block->conversation_id ? GatedConversation::query()->find($block->conversation_id) : null;

        return [
            'id' => (string) $block->id,
            'account' => $block->target_profile_id ? AccountService::get($block->target_profile_id, true) : null,
            'domain' => $block->target_domain,
            'status_id' => $conversation ? (string) $conversation->status_id : null,
            'created_at' => $block->created_at?->toIso8601String(),
        ];
    }

    private function owned(string $statusId, int $pid): GatedConversation
    {
        abort_unless(ctype_digit($statusId), 404, 'Record not found');

        return GatedConversation::query()
            ->where('status_id', (int) $statusId)
            ->where('profile_id', $pid)
            ->firstOrFail();
    }

    private function ownedRequest(string $id, int $pid): GatedComment
    {
        abort_unless(ctype_digit($id), 404, 'Record not found');

        $gated = GatedComment::query()->find((int) $id);

        abort_unless(
            $gated && GatedConversation::query()->whereKey($gated->conversation_id)->where('profile_id', $pid)->exists(),
            404,
            'Record not found'
        );

        return $gated;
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

    private function json(array $data, array $headers = []): JsonResponse
    {
        return response()->json($data, 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
