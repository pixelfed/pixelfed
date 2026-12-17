<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Services\DirectMessageChatService;
use App\Services\DirectMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectChatController extends Controller
{
    public function __construct(
        protected DirectMessageService $service,
        protected DirectMessageChatService $chat,
    ) {}

    public function show(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();

        abort_if(! $user || ! $user->profile_id, 403);

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        abort_unless($this->service->canUseDirectMessages($user), 403, 'Invalid permissions for this action');
        abort_unless(is_numeric($id), 404);

        $found = $this->service->conversationFor($id, (int) $user->profile_id);

        abort_if(! $found, 404);

        [$conversation] = $found;

        $others = Profile::query()
            ->whereIn('id', array_diff($this->service->participantIds($conversation), [(int) $user->profile_id]))
            ->get();
        $partner = $this->chat->partner($conversation, $others, false);

        return response()->json([
            'chat' => $partner !== null,
            'software' => $partner ? DirectMessageChatService::name($this->chat->software($partner, false)) : null,
            'host' => $partner?->domain,
        ]);
    }
}
