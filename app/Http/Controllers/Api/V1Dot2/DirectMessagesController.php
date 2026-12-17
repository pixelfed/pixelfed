<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\DirectConversationController;
use App\Models\DmConversation;
use App\Models\DmMessage;
use App\Services\DirectMessageLikeService;
use App\Services\DirectMessageLinkService;
use App\Services\DirectMessagePayloadService;
use App\Services\DirectMessageService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectMessagesController extends DirectConversationController
{
    public function __construct(
        DirectMessageService $service,
        DirectMessagePayloadService $payloads,
        protected DirectMessageLinkService $links,
        protected DirectMessageLikeService $likes,
    ) {
        parent::__construct($service, $payloads);
    }

    public function feed(Request $request, $id): JsonResponse
    {
        $page = $this->messages($request, $id)->getData(true);
        $page['data'] = $this->withLikes(
            $this->withLanguage($this->links->decorate($page['data'], $request->user())),
            (int) $request->user()->profile_id
        );

        return response()->json($page, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function compose(Request $request, $id): JsonResponse
    {
        $this->validate($request, [
            'link_preview' => 'sometimes|boolean',
        ]);

        $meta = $request->has('link_preview') && ! $request->boolean('link_preview') ? ['link_preview' => false] : null;
        $message = $this->deliver($request, $id, $meta);
        $payload = $this->links->decorate([$this->payloads->message($message, (int) $request->user()->profile_id)], $request->user());
        $payload[0]['language'] = $message->language;
        $payload = $this->withLikes($payload, (int) $request->user()->profile_id);

        return response()->json($payload[0], 201, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function conversations(Request $request): JsonResponse
    {
        $page = $this->index($request)->getData(true);
        $page['data'] = $this->withLastLike($page['data'], (int) $request->user()->profile_id);

        return response()->json($page, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'filter' => 'sometimes|string|in:primary,requests,hidden',
        ]);

        $pid = (int) $request->user()->profile_id;
        $marked = $this->service->markAllRead($pid, (string) $request->input('filter', 'primary'));

        return response()->json([
            'marked' => $marked,
            'counts' => $this->service->unreadCounts($pid),
        ]);
    }

    public function conversation(Request $request, $id): JsonResponse
    {
        $data = $this->show($request, $id)->getData(true);

        return response()->json(
            $this->withLastLike([$data], (int) $request->user()->profile_id)[0],
            200,
            [],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    public function like(Request $request, $id, $messageId): JsonResponse
    {
        $message = $this->likeTarget($request, $id, $messageId);
        $this->likes->like($message, $request->user()->profile);

        return $this->likeState($message, (int) $request->user()->profile_id);
    }

    public function unlike(Request $request, $id, $messageId): JsonResponse
    {
        $message = $this->likeTarget($request, $id, $messageId);
        $this->likes->unlike($message, $request->user()->profile);

        return $this->likeState($message, (int) $request->user()->profile_id);
    }

    protected function likeTarget(Request $request, $id, $messageId): DmMessage
    {
        $this->authorizeRequest($request, 'write');
        abort_if(UserRoleService::denies($request->user(), 'can-like'), 403, 'Invalid permissions for this action');
        abort_unless(is_numeric($messageId), 404);

        [$conversation] = $this->resolve($request, $id);

        $message = DmMessage::where('conversation_id', $conversation->id)->find($messageId);

        abort_if(! $message, 404);
        abort_if(in_array((int) $message->profile_id, $this->payloads->blockedIds((int) $request->user()->profile_id), true), 404);

        return $message;
    }

    protected function likeState(DmMessage $message, int $viewerId): JsonResponse
    {
        return response()->json(array_merge(
            ['id' => (string) $message->id, 'conversation_id' => (string) $message->conversation_id],
            $this->likes->summary($message, $viewerId, $this->payloads->blockedIds($viewerId))
        ));
    }

    protected function withLikes(array $messages, int $viewerId): array
    {
        $summaries = $this->likes->summaries(
            array_map(fn (array $message) => (int) ($message['id'] ?? 0), $messages),
            $viewerId,
            $this->payloads->blockedIds($viewerId)
        );

        return array_map(
            fn (array $message) => array_merge(
                $message,
                $summaries[(int) ($message['id'] ?? 0)] ?? ['likes_count' => 0, 'liked' => false, 'liked_by' => []]
            ),
            $messages
        );
    }

    protected function withLastLike(array $conversations, int $viewerId): array
    {
        $ids = array_values(array_filter(array_map(fn (array $conversation) => (int) ($conversation['id'] ?? 0), $conversations)));
        $rows = $ids ? DmConversation::whereIn('id', $ids)->get(['id', 'last_like_id', 'last_message_at']) : collect();
        $last = $this->likes->lastLikes($rows, $viewerId, $this->payloads->blockedIds($viewerId));

        return array_map(function (array $conversation) use ($last) {
            $conversation['last_like'] = $last[(int) ($conversation['id'] ?? 0)] ?? null;

            return $conversation;
        }, $conversations);
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    protected function withLanguage(array $messages): array
    {
        $ids = array_values(array_filter(array_map(fn (array $message) => (int) ($message['id'] ?? 0), $messages)));
        $languages = $ids ? DmMessage::query()->whereIn('id', $ids)->pluck('language', 'id')->all() : [];

        return array_map(function (array $message) use ($languages) {
            $message['language'] = $languages[(int) ($message['id'] ?? 0)] ?? null;

            return $message;
        }, $messages);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'url' => 'required|string|max:2000|starts_with:http://,https://',
        ]);

        return response()->json(
            $this->links->preview((string) $request->input('url'), $request->user()),
            200,
            [],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
