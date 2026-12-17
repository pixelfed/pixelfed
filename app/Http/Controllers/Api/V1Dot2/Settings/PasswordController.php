<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Mail\PasswordChange;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Throwable;

class PasswordController extends BaseSettingsController
{
    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        $this->validate($request, [
            'password' => 'required|string|min:'.config('pixelfed.min_password_length', 8).'|max:1000|confirmed|different:current_password',
            'revoke_other_sessions' => 'sometimes|boolean',
        ]);
        $this->confirmPassword($request, $user, 'current_password');

        $password = (string) $request->input('password');
        $revokeOthers = $request->boolean('revoke_other_sessions');

        $user->password = Hash::make($password);
        $user->save();

        $revoked = 0;

        if ($revokeOthers) {
            $current = $user->token();
            $currentId = $current instanceof Token ? $current->getKey() : null;

            $ids = $user->tokens()
                ->when($currentId, fn ($query) => $query->whereKeyNot($currentId))
                ->where('revoked', false)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                $revoked = $user->tokens()->whereIn('id', $ids)->update(['revoked' => true]);
                RefreshToken::whereIn('access_token_id', $ids)->update(['revoked' => true]);
            }

            $guard = Auth::guard('web');
            if ($request->hasSession() && $guard instanceof SessionGuard && $guard->user()) {
                $guard->logoutOtherDevices($password);
            }
        }

        $this->logAction(
            $request,
            $user,
            'account.edit.password',
            $revokeOthers ? "Password changed, {$revoked} other session(s) signed out" : 'Password changed'
        );

        try {
            Mail::to($user)->send(new PasswordChange($user));
        } catch (Throwable $e) {
            report($e);
        }

        return $this->json([
            'updated' => true,
            'revoked_sessions' => $revoked,
        ]);
    }
}
