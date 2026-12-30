<?php

namespace App\Http\Controllers;

use App\Models\AdminInvite;
use App\Models\User;
use App\Rules\NotRegistrationBlocked;
use App\Rules\ValidUsername;
use App\Services\EmailService;
use App\Services\EmailVerificationService;
use App\Services\PendingLoginService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Purify;

class AdminInviteController extends Controller
{
    public function __construct()
    {
        abort_if(! config('instance.admin_invites.enabled'), 404);
    }

    public function index(Request $request, $code): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect('/');
        }

        $invite = $this->inviteForCode($code);

        return view('invite.admin_invite', [
            'code' => $code,
            'invite' => $invite,
            'state' => $this->inviteState($invite),
        ]);
    }

    public function register(Request $request, $code): RedirectResponse
    {
        if ($request->user()) {
            return redirect('/');
        }

        $invite = $this->inviteForCode($code);

        if ($this->inviteState($invite) !== 'ok') {
            return redirect()->back();
        }

        $this->validate($request, $this->registrationRules() + [
            'password' => 'required|string|min:'.config('pixelfed.min_password_length').'|confirmed',
        ]);

        $user = $this->registerWithInvite($request, $invite);

        if (EmailVerificationService::required($user)) {
            return $this->verifyFirst($request, $user);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function apiVerifyCheck(Request $request): JsonResponse
    {
        $this->validate($request, [
            'token' => 'required|string|max:255',
        ]);

        $invite = $this->findInvite($request);
        abort_if(! $invite, 404);
        abort_if($invite->expires_at && $invite->expires_at->lt(now()), 400, 'Invite has expired.');
        abort_if($invite->max_uses && $invite->uses >= $invite->max_uses, 400, 'Maximum invites reached.');
        $res = [
            'message' => $invite->message,
            'max_uses' => $invite->max_uses,
            'sev' => $invite->skip_email_verification,
        ];

        return response()->json($res);
    }

    public function apiUsernameCheck(Request $request): JsonResponse
    {
        $this->validate($request, [
            'token' => 'required|string|max:255',
            'username' => 'required',
        ]);

        $invite = $this->findInvite($request);
        abort_if(! $invite, 404);
        abort_if($invite->expires_at && $invite->expires_at->lt(now()), 400, 'Invite has expired.');
        abort_if($invite->max_uses && $invite->uses >= $invite->max_uses, 400, 'Maximum invites reached.');

        $usernameRules = [
            'required',
            'min:2',
            'max:30',
            'unique:users',
            new ValidUsername,
            new NotRegistrationBlocked('username'),
        ];

        $rules = ['username' => $usernameRules];
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        return response()->json([]);
    }

    public function apiEmailCheck(Request $request): JsonResponse
    {
        $this->validate($request, [
            'token' => 'required|string|max:255',
            'email' => 'required',
        ]);

        $invite = $this->findInvite($request);
        abort_if(! $invite, 404);
        abort_if($invite->expires_at && $invite->expires_at->lt(now()), 400, 'Invite has expired.');
        abort_if($invite->max_uses && $invite->uses >= $invite->max_uses, 400, 'Maximum invites reached.');

        $emailRules = [
            'required',
            'string',
            'email:strict,rfc,dns,spoof,filter',
            'max:255',
            'unique:users',
            function ($attribute, $value, $fail) {
                $banned = EmailService::isBanned($value);
                if ($banned) {
                    return $fail('Email is invalid.');
                }
            },
            new NotRegistrationBlocked('email'),
        ];

        $rules = ['email' => $emailRules];
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        return response()->json([]);
    }

    public function apiRegister(Request $request): JsonResponse|RedirectResponse
    {
        $this->validate($request, ['token' => 'required|string|max:255'] + $this->registrationRules() + [
            'password' => 'required|string|min:'.config('pixelfed.min_password_length'),
            'password_confirm' => 'required|same:password',
        ]);

        $invite = $this->findInvite($request) ?? throw (new ModelNotFoundException)->setModel(AdminInvite::class);
        abort_if($invite->expires_at && $invite->expires_at->lt(now()), 400, 'Invite expired');
        abort_if($invite->max_uses && $invite->uses >= $invite->max_uses, 400, 'Maximum invites reached.');

        $user = $this->registerWithInvite($request, $invite);

        if (EmailVerificationService::required($user)) {
            return $this->verifyFirst($request, $user);
        }

        if (Auth::attempt([
            'email' => $request->input('email'),
            'password' => $request->input('password'),
        ])) {
            $request->session()->regenerate();

            return redirect()->intended('/');
        }

        return response()->json([], 400);
    }

    /**
     * @return array<string, mixed>
     */
    protected function registrationRules(): array
    {
        return [
            'username' => [
                'required',
                'min:2',
                'max:30',
                'unique:users',
                new ValidUsername,
                new NotRegistrationBlocked('username'),
            ],
            'name' => 'nullable|string|max:'.config('pixelfed.max_name_length'),
            'email' => [
                'required',
                'string',
                'email:strict,rfc,dns,spoof,filter',
                'max:255',
                'unique:users',
                function ($attribute, $value, $fail) {
                    $banned = EmailService::isBanned($value);
                    if ($banned) {
                        return $fail('Email is invalid.');
                    }
                },
                new NotRegistrationBlocked('email'),
            ],
        ];
    }

    protected function registerWithInvite(Request $request, AdminInvite $invite): User
    {
        $invite->uses = $invite->uses + 1;

        event(new Registered($user = User::create([
            'name' => Purify::clean($request->input('name')) ?? $request->input('username'),
            'username' => $request->input('username'),
            'email' => $request->input('email'),
            'password' => Hash::make($request->input('password')),
            'app_register_ip' => $request->ip(),
            'register_source' => $invite->skip_email_verification ? AdminInvite::SOURCE : AdminInvite::SOURCE_VERIFY,
        ])));

        Sleep::sleep(5);

        $invite->used_by = array_merge($invite->used_by ?? [], [[
            'user_id' => $user->id,
            'username' => $user->username,
        ]]);
        $invite->save();

        if ($invite->skip_email_verification) {
            $user->email_verified_at = now();
            $user->save();
        } else {
            EmailVerificationService::send($user);
        }

        return $user;
    }

    protected function verifyFirst(Request $request, User $user): RedirectResponse
    {
        PendingLoginService::start($request, $user, false, PendingLoginService::STEP_VERIFY);

        return redirect()->route('login', ['step' => PendingLoginService::STEP_VERIFY]);
    }

    protected function inviteForCode(mixed $code): ?AdminInvite
    {
        if (! is_string($code) || $code === '' || strlen($code) > 255) {
            return null;
        }

        $invite = AdminInvite::whereInviteCode($code)->first();

        return $invite && hash_equals((string) $invite->invite_code, $code) ? $invite : null;
    }

    protected function inviteState(?AdminInvite $invite): string
    {
        return match (true) {
            ! $invite => 'invalid',
            $invite->expires_at && $invite->expires_at->lt(now()) => 'expired',
            $invite->max_uses && $invite->uses >= $invite->max_uses => 'used',
            default => 'ok',
        };
    }

    protected function findInvite(Request $request): ?AdminInvite
    {
        return $this->inviteForCode($request->input('token'));
    }
}
