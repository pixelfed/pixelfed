<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityIntentService;
use App\Services\PublicContentService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivityIntentsController extends Controller
{
    public function lookup(Request $request, ActivityIntentService $intents): JsonResponse
    {
        abort_unless(ActivityIntentService::enabled(), 404);
        abort_if(PublicContentService::restricted() && $request->user() === null && ! Auth::guard('api')->check(), 403, 'This server requires an account');

        $request->validate([
            'handle' => 'required|string|max:320',
        ]);

        $result = $intents->lookup($request->input('handle'));

        if (isset($result['error'])) {
            return $this->json($result, 422);
        }

        return $this->json($result);
    }

    public function resolve(Request $request): JsonResponse
    {
        abort_unless(ActivityIntentService::enabled(), 404);

        $user = $request->user();
        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan('read')) {
            abort(403, 'Missing required scope: read');
        }

        $data = $request->validate([
            'type' => 'required|string|in:'.implode(',', ActivityIntentService::PAGES),
            'object' => 'required|string|max:2000',
        ]);

        $uri = Helpers::validateUrl($data['object']);
        abort_unless(is_string($uri), 404, 'Record not found');

        if ($data['type'] === 'follow') {
            $profile = Helpers::profileFetch($uri);
            abort_unless($profile && ! $profile->status, 404, 'Record not found');

            return $this->json(['type' => 'account', 'id' => (string) $profile->id]);
        }

        $status = Helpers::statusFetch($uri);
        abort_unless($status && ! $status->reblog_of_id, 404, 'Record not found');

        return $this->json(['type' => 'status', 'id' => (string) $status->id]);
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
