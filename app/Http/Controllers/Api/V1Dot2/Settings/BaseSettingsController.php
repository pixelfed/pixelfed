<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Http\Controllers\Controller;
use App\Models\AccountLog;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

abstract class BaseSettingsController extends Controller
{
    protected function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);
        abort_if(! $user->token() || ! $user->tokenCan($scope), 403, 'Missing required scope: '.$scope);

        return $user;
    }

    protected function confirmPassword(Request $request, User $user, string $field = 'password'): void
    {
        $this->validate($request, [
            $field => 'required|string|max:1000',
        ]);

        if (! Hash::check((string) $request->input($field), (string) $user->password)) {
            throw ValidationException::withMessages([
                $field => 'The password you entered is incorrect.',
            ]);
        }
    }

    protected function userSettings(User $user): UserSetting
    {
        $settings = UserSetting::firstOrCreate(['user_id' => $user->id]);

        if ($settings->wasRecentlyCreated) {
            $settings->refresh();
        }

        return $settings;
    }

    protected function logAction(Request $request, User $user, string $action, string $message): void
    {
        $log = new AccountLog;
        $log->user_id = $user->id;
        $log->item_id = $user->id;
        $log->item_type = User::class;
        $log->action = $action;
        $log->message = $message;
        $log->link = null;
        $log->ip_address = $request->ip();
        $log->user_agent = $request->userAgent();
        $log->save();
    }

    protected function json(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json($data, $status, array_filter($headers), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function paginated(CursorPaginator $paginator, mixed $items): JsonResponse
    {
        $headers = [];

        if ($paginator->hasMorePages() && $paginator->nextPageUrl()) {
            $headers['Link'] = '<'.$paginator->nextPageUrl().'>; rel="next"';
        }

        return $this->json($items, 200, $headers);
    }
}
