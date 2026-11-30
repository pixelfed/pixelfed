<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\EmailVerification;
use App\Models\User;
use App\Rules\NotRegistrationBlocked;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class EmailController extends BaseSettingsController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        $this->validate($request, [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                new NotRegistrationBlocked('email'),
            ],
        ]);
        $this->confirmPassword($request, $user);

        $email = trim((string) $request->input('email'));

        if (strtolower((string) $user->email) === strtolower($email)) {
            return $this->json($this->format($user));
        }

        $verify = (bool) config_cache('pixelfed.enforce_email_verification');

        $user->email = $email;

        if ($verify) {
            $user->email_verified_at = $user->is_admin ? now() : null;
            EmailVerification::whereUserId($user->id)->delete();
        }

        $user->save();
        Cache::forget('user:account:id:'.$user->id);

        $this->logAction($request, $user, 'account.edit.email', 'Email changed');

        if ($verify && is_null($user->email_verified_at)) {
            EmailVerificationService::send($user);
        }

        return $this->json($this->format($user));
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_if(! is_null($user->email_verified_at), 422, 'Your email address is already verified.');

        if (! EmailVerificationService::send($user)) {
            return $this->json([
                'error' => 'A verification email was sent a moment ago. Check your inbox, then try again in a minute.',
            ], 429);
        }

        return $this->json($this->format($user));
    }

    protected function format(User $user): array
    {
        return [
            'email' => $user->email,
            'verified' => ! is_null($user->email_verified_at),
            'verified_at' => $user->email_verified_at ? now()->parse($user->email_verified_at)->toIso8601String() : null,
            'verification_required' => (bool) config_cache('pixelfed.enforce_email_verification'),
        ];
    }
}
