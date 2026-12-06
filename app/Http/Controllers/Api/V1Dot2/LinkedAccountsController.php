<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Auth\LinkedAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LinkedAccountsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->sessionUser($request);

        return $this->json([
            'accounts' => LinkedAccountService::accounts($request, $user, $request->boolean('unread', true)),
            'max' => LinkedAccountService::MAX,
            'can_add' => ! LinkedAccountService::atCapacity($request),
        ]);
    }

    public function switch(Request $request): JsonResponse
    {
        $this->sessionUser($request);

        $this->validate($request, [
            'id' => 'required|integer|min:1',
        ]);

        $result = LinkedAccountService::switchTo($request, (int) $request->input('id'));

        if (! $result['ok']) {
            $messages = [
                'not_linked' => __('That account is not signed in here anymore. Sign in to add it again.'),
                'unavailable' => __('That account is no longer available.'),
                'needs_login' => __('Sign in to that account again to switch to it.'),
            ];

            return $this->json([
                'reason' => $result['reason'],
                'message' => $messages[$result['reason']] ?? $messages['unavailable'],
            ], $result['reason'] === 'needs_login' ? 409 : 422);
        }

        return $this->json([
            'active' => AccountService::get((int) $result['user']?->profile_id, true),
        ]);
    }

    public function remove(Request $request): JsonResponse
    {
        $this->sessionUser($request);

        $this->validate($request, [
            'id' => 'required|integer|min:1',
        ]);

        $result = LinkedAccountService::remove($request, (int) $request->input('id'));

        return $this->json([
            'logged_in' => $result['logged_in'],
            'active' => $result['active'] ? AccountService::get((int) $result['active']->profile_id, true) : null,
        ]);
    }

    protected function sessionUser(Request $request): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $request->hasSession() || $request->bearerToken() !== null, 403, 'Account switching is only available in the web app.');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
