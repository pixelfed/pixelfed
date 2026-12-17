<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\AccountLog;
use App\Models\User;
use App\Services\PendingLoginService;
use App\Services\UserAgentService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class SecurityController extends BaseSettingsController
{
    protected const BACKUP_CODE_COUNT = 11;

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:read');

        return $this->json($this->format($user));
    }

    public function activity(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:read');

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
        ]);

        $page = AccountLog::whereUserId($user->id)
            ->orderByDesc('id')
            ->cursorPaginate((int) $request->input('limit', 20))
            ->withQueryString();

        $items = collect($page->items())
            ->map(function (AccountLog $log) {
                $agent = new UserAgentService;
                $agent->setUserAgent((string) $log->user_agent);

                return [
                    'id' => (string) $log->id,
                    'action' => $log->action,
                    'message' => $log->message,
                    'ip_address' => $log->ip_address,
                    'browser' => $log->user_agent ? $agent->browser() : null,
                    'platform' => $log->user_agent ? $agent->platform() : null,
                    'is_mobile' => $log->user_agent ? $agent->isMobile() : false,
                    'created_at' => $log->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return $this->paginated($page, $items);
    }

    public function twoFactorSetup(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_if($this->twoFactorEnabled($user), 422, 'Two-factor authentication is already enabled.');

        $this->confirmPassword($request, $user);

        $google2fa = app(Google2FA::class);
        $secret = $google2fa->generateSecretKey(32);
        $otpauth = $google2fa->getQRCodeUrl(config('pixelfed.domain.app'), $user->username, $secret);

        $writer = new Writer(new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd));
        $svg = $writer->writeString($otpauth);

        $user->{'2fa_secret'} = $secret;
        $user->save();

        return $this->json([
            'secret' => $secret,
            'otpauth_url' => $otpauth,
            'qr_code' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ]);
    }

    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_if($this->twoFactorEnabled($user), 422, 'Two-factor authentication is already enabled.');
        abort_if(empty($user->{'2fa_secret'}), 422, 'Start the two-factor setup first.');

        $this->validate($request, [
            'code' => 'required|digits:6',
        ]);

        if (! (new Google2FA)->verifyKey($user->{'2fa_secret'}, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Codes change every 30 seconds, so try the newest one.',
            ]);
        }

        $codes = $this->generateBackupCodes();
        $user->{'2fa_enabled'} = true;
        $user->{'2fa_backup_codes'} = json_encode($codes);
        $user->{'2fa_setup_at'} = now();
        $user->save();

        $this->logAction($request, $user, 'account.security.2fa.enable', 'Two-factor authentication enabled');

        return $this->json([
            'backup_codes' => $codes,
            'two_factor' => $this->formatTwoFactor($user),
        ]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_unless($this->twoFactorEnabled($user), 422, 'Two-factor authentication is not enabled.');

        $this->validate($request, [
            'regenerate' => 'sometimes|boolean',
        ]);
        $this->confirmPassword($request, $user);

        if ($request->boolean('regenerate')) {
            $codes = $this->generateBackupCodes();
            $user->{'2fa_backup_codes'} = json_encode($codes);
            $user->save();

            $this->logAction($request, $user, 'account.security.2fa.recovery', 'Two-factor recovery codes regenerated');
        } else {
            $codes = $this->backupCodes($user);
        }

        return $this->json([
            'backup_codes' => array_values($codes),
            'two_factor' => $this->formatTwoFactor($user),
        ]);
    }

    public function twoFactorDisable(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'security:write');

        abort_unless($this->twoFactorEnabled($user), 422, 'Two-factor authentication is not enabled.');

        $this->validate($request, [
            'code' => 'required|string|min:6|max:24',
        ]);

        if (! PendingLoginService::verifyCode($user, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => 'That code is not valid. Use a code from your authenticator app or an unused recovery code.',
            ]);
        }

        $user->{'2fa_enabled'} = false;
        $user->{'2fa_secret'} = null;
        $user->{'2fa_backup_codes'} = null;
        $user->{'2fa_setup_at'} = null;
        $user->save();

        $this->logAction($request, $user, 'account.security.2fa.remove', 'Two-factor authentication removed');

        return $this->json($this->format($user));
    }

    protected function format(User $user): array
    {
        return [
            'two_factor' => $this->formatTwoFactor($user),
            'can_deactivate' => (bool) config('pixelfed.account_deletion') && ! $user->is_admin,
            'can_delete' => (bool) config('pixelfed.account_deletion') && ! $user->is_admin,
        ];
    }

    protected function formatTwoFactor(User $user): array
    {
        $enabled = $this->twoFactorEnabled($user);
        $setupAt = $user->{'2fa_setup_at'};

        return [
            'enabled' => $enabled,
            'setup_at' => $enabled && $setupAt ? now()->parse($setupAt)->toIso8601String() : null,
            'recovery_codes_remaining' => $enabled ? count($this->backupCodes($user)) : 0,
        ];
    }

    protected function twoFactorEnabled(User $user): bool
    {
        return (bool) $user->{'2fa_enabled'} && ! empty($user->{'2fa_secret'});
    }

    protected function backupCodes(User $user): array
    {
        $codes = $user->{'2fa_backup_codes'};

        if (is_string($codes)) {
            $codes = json_decode($codes, true);
        }

        return is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];
    }

    protected function generateBackupCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::BACKUP_CODE_COUNT; $i++) {
            $codes[] = Str::random(24);
        }

        return $codes;
    }
}
