<?php

namespace App\Http\Controllers;

use App\Jobs\CuratedOnboarding\CuratedOnboardingNotifyAdminNewApplicationPipeline;
use App\Jobs\CuratedOnboarding\CuratedOnboardingNotifyAdminUserResponsePipeline;
use App\Mail\CuratedRegisterConfirmEmail;
use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use App\Rules\NotRegistrationBlocked;
use App\Rules\ValidUsername;
use App\Services\CuratedOnboardingService;
use App\Services\EmailService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class CuratedRegisterController extends Controller
{
    /**
     * Whether a captcha should be enforced on the curated registration flow.
     *
     * True when the curated-registration-specific flag is on, or when the
     * platform captcha is enabled with its "curated_register" surface active.
     */
    protected function curatedCaptchaEnabled(): bool
    {
        return app('captcha.manager')->activeOn('curated_register');
    }

    public function preCheck($allowWhenDisabled = false): void
    {
        if (! $allowWhenDisabled) {
            abort_unless((bool) config_cache('instance.curated_registration.enabled'), 404);

            if ((bool) config_cache('pixelfed.open_registration')) {
                abort_if(config('instance.curated_registration.state.only_enabled_on_closed_reg'), 404);
            } else {
                abort_unless(config('instance.curated_registration.state.fallback_on_closed_reg'), 404);
            }
        } else {
            abort_unless(config('instance.curated_registration.state.fallback_on_closed_reg'), 404);
        }
    }

    public function index(Request $request): View
    {
        abort_if($request->user(), 404);

        return view('auth.curated-register.index', ['step' => 1]);
    }

    public function concierge(Request $request): View
    {
        abort_if($request->user(), 404);
        $this->preCheck(true);
        $emailConfirmed = $request->session()->has('cur-reg-con.email-confirmed') &&
            $request->has('next') &&
            $request->session()->has('cur-reg-con.cr-id');

        return view('auth.curated-register.concierge', ['emailConfirmed' => $emailConfirmed]);
    }

    public function conciergeResponseSent(Request $request): View
    {
        $this->preCheck(true);

        return view('auth.curated-register.user_response_sent');
    }

    public function conciergeFormShow(Request $request): View
    {
        abort_if($request->user(), 404);
        $this->preCheck(true);
        abort_unless(
            $request->session()->has('cur-reg-con.email-confirmed') &&
                $request->session()->has('cur-reg-con.cr-id') &&
                $request->session()->has('cur-reg-con.ac-id'),
            404
        );
        $crid = $request->session()->get('cur-reg-con.cr-id');
        $arid = $request->session()->get('cur-reg-con.ac-id');
        $showCaptcha = $this->curatedCaptchaEnabled();
        if ($attempts = $request->session()->get('cur-reg-con-attempt')) {
            $showCaptcha = $showCaptcha && $attempts >= 2;
        } else {
            $showCaptcha = false;
        }
        $activity = CuratedRegisterActivity::whereRegisterId($crid)->whereFromAdmin(true)->findOrFail($arid);

        return view('auth.curated-register.concierge_form', ['activity' => $activity, 'showCaptcha' => $showCaptcha]);
    }

    public function conciergeFormStore(Request $request): RedirectResponse|View
    {
        abort_if($request->user(), 404);
        $this->preCheck(true);
        $request->session()->increment('cur-reg-con-attempt');
        abort_unless(
            $request->session()->has('cur-reg-con.email-confirmed') &&
                $request->session()->has('cur-reg-con.cr-id') &&
                $request->session()->has('cur-reg-con.ac-id'),
            404
        );
        $attempts = $request->session()->get('cur-reg-con-attempt');
        $messages = [];
        $rules = [
            'response' => 'required|string|min:5|max:1000',
            'crid' => 'required|integer|min:1',
            'acid' => 'required|integer|min:1',
        ];
        if ($this->curatedCaptchaEnabled() && $attempts >= 3) {
            $captchaField = app('captcha.manager')->active()->responseField();
            $rules[$captchaField] = 'required|captcha_verify';
            $messages[$captchaField.'.required'] = 'The captcha must be filled';
        }
        $this->validate($request, $rules, $messages);
        $crid = $request->session()->get('cur-reg-con.cr-id');
        $acid = $request->session()->get('cur-reg-con.ac-id');
        abort_if((string) $crid !== $request->input('crid'), 404);
        abort_if((string) $acid !== $request->input('acid'), 404);

        if (CuratedRegisterActivity::whereRegisterId($crid)->whereReplyToId($acid)->exists()) {
            return redirect()->back()->withErrors(['code' => 'You already replied to this request.']);
        }

        $act = CuratedRegisterActivity::create([
            'register_id' => $crid,
            'reply_to_id' => $acid,
            'type' => 'user_response',
            'message' => $request->input('response'),
            'from_user' => true,
            'action_required' => true,
        ]);

        CuratedRegister::findOrFail($crid)->update(['user_has_responded' => true]);

        if (config('instance.curated_registration.notify.admin.on_user_response')) {
            CuratedOnboardingNotifyAdminUserResponsePipeline::dispatch($act);
        }

        $request->session()->pull('cur-reg-con');
        $request->session()->pull('cur-reg-con-attempt');

        return view('auth.curated-register.user_response_sent');
    }

    public function conciergeStore(Request $request): RedirectResponse
    {
        abort_if($request->user(), 404);
        $this->preCheck(true);
        $rules = [
            'sid' => 'required_if:action,email|integer|min:1|max:20000000',
            'id' => 'required_if:action,email|integer|min:1|max:20000000',
            'code' => 'required_if:action,email',
            'action' => 'required|string|in:email,message',
            'email' => 'required_if:action,email|email',
            'response' => 'required_if:action,message|string|min:20|max:1000',
        ];
        $messages = [];
        if ($this->curatedCaptchaEnabled()) {
            $captchaField = app('captcha.manager')->active()->responseField();
            $rules[$captchaField] = 'required|captcha_verify';
            $messages[$captchaField.'.required'] = 'The captcha must be filled';
        }
        $this->validate($request, $rules, $messages);

        $action = $request->input('action');
        $sid = $request->input('sid');
        $id = $request->input('id');
        $code = $request->input('code');
        $email = $request->input('email');

        $cr = CuratedRegister::whereIsClosed(false)->findOrFail($sid);
        $ac = CuratedRegisterActivity::whereRegisterId($cr->id)->whereFromAdmin(true)->findOrFail($id);

        if (! hash_equals($ac->secret_code, $code)) {
            return redirect()->back()->withErrors(['code' => 'Invalid code']);
        }

        if (! hash_equals($cr->email, $email)) {
            return redirect()->back()->withErrors(['email' => 'Invalid email']);
        }

        $request->session()->put('cur-reg-con.email-confirmed', true);
        $request->session()->put('cur-reg-con.cr-id', $cr->id);
        $request->session()->put('cur-reg-con.ac-id', $ac->id);
        $emailConfirmed = true;

        return redirect('/auth/sign_up/concierge/form');
    }

    public function confirmEmail(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(true);

        return view('auth.curated-register.confirm_email');
    }

    public function emailConfirmed(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(true);

        return view('auth.curated-register.email_confirmed');
    }

    public function resendConfirmation(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(true);

        return view('auth.curated-register.resend-confirmation');
    }

    public function resendConfirmationProcess(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(true);
        $rules = [
            'email' => [
                'required',
                'string',
                app()->environment() === 'production' ? 'email:rfc,dns,spoof' : 'email',
                'exists:curated_registers',
            ],
        ];

        $messages = [];

        if ($this->curatedCaptchaEnabled()) {
            $captchaField = app('captcha.manager')->active()->responseField();
            $rules[$captchaField] = 'required|captcha_verify';
            $messages[$captchaField.'.required'] = 'The captcha must be filled';
        }

        $this->validate($request, $rules, $messages);

        $cur = CuratedRegister::whereEmail($request->input('email'))->whereIsClosed(false)->first();
        if (! $cur) {
            return redirect()->back()->withErrors(['email' => 'The selected email is invalid.']);
        }

        $totalCount = CuratedRegisterActivity::whereRegisterId($cur->id)
            ->whereType('user_resend_email_confirmation')
            ->count();

        if ($totalCount && $totalCount >= config('instance.curated_registration.resend_confirmation_limit')) {
            return redirect()->back()->withErrors(['email' => 'You have re-attempted too many times. To proceed with your application, please contact the admin team.']);
        }

        $count = CuratedRegisterActivity::whereRegisterId($cur->id)
            ->whereType('user_resend_email_confirmation')
            ->where('created_at', '>', now()->subHours(12))
            ->count();

        if ($count) {
            return redirect()->back()->withErrors(['email' => 'You can only re-send the confirmation email once per 12 hours. Try again later.']);
        }

        DB::transaction(function () use ($cur) {
            $cur->verify_code = Str::random(40);
            $cur->created_at = now();
            $cur->save();

            CuratedRegisterActivity::create([
                'register_id' => $cur->id,
                'type' => 'user_resend_email_confirmation',
                'admin_only_view' => true,
                'from_admin' => false,
                'from_user' => false,
                'action_required' => false,
            ]);

            Mail::to($cur->email)->send(new CuratedRegisterConfirmEmail($cur));
        });

        return view('auth.curated-register.resent-confirmation');
    }

    public function confirmEmailHandle(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(true);
        $rules = [
            'sid' => 'required|integer',
            'code' => 'required|string|max:255',
        ];
        $messages = [];
        if ($this->curatedCaptchaEnabled()) {
            $captchaField = app('captcha.manager')->active()->responseField();
            $rules[$captchaField] = 'required|captcha_verify';
            $messages[$captchaField.'.required'] = 'The captcha must be filled';
        }
        $this->validate($request, $rules, $messages);

        $cr = CuratedRegister::whereNull('email_verified_at')
            ->where('is_closed', false)
            ->where('created_at', '>', now()->subDays(CuratedOnboardingService::CONFIRM_DAYS))
            ->find($request->input('sid'));
        if (! $cr) {
            return redirect(route('help.email-confirmation-issues'));
        }
        if (! hash_equals($cr->verify_code, $request->input('code'))) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $cr->email_verified_at = now();
        $cr->save();

        if (config('instance.curated_registration.notify.admin.on_verify_email.enabled')) {
            CuratedOnboardingNotifyAdminNewApplicationPipeline::dispatch($cr);
        }

        return view('auth.curated-register.email_confirmed');
    }

    public function proceed(Request $request): RedirectResponse|View
    {
        if ($request->user()) {
            return redirect(route('help.email-confirmation-issues'));
        }
        $this->preCheck(false);
        $this->validate($request, [
            'step' => 'required|integer|in:1,2,3,4',
        ]);
        $step = $request->input('step');

        switch ($step) {
            case 1:
                $ageGate = $this->ageGate($request);
                if ($ageGate->fails()) {
                    return redirect('/auth/sign_up')->withErrors($ageGate);
                }
                $step = 2;
                $request->session()->put('cur-step', 1);

                return view('auth.curated-register.index', ['step' => $step]);

            case 2:
                if ((int) $request->session()->get('cur-step', 0) < 1) {
                    return $this->restart();
                }
                $this->stepTwo($request);
                $step = 3;
                $request->session()->put('cur-step', 2);

                return view('auth.curated-register.index', ['step' => $step]);

            case 3:
                if (
                    (int) $request->session()->get('cur-step', 0) < 2 ||
                    ! $request->session()->has('cur-reg.form-username') ||
                    ! $request->session()->has('cur-reg.form-password')
                ) {
                    return $this->restart();
                }
                $this->stepThree($request);
                $step = 3;
                $request->session()->put('cur-step', 3);
                $verifiedEmail = true;
                $request->session()->pull('cur-reg');

                return view('auth.curated-register.index', ['step' => $step, 'verifiedEmail' => $verifiedEmail]);

            default:
                return redirect(route('help.email-confirmation-issues'));
        }
    }

    protected function stepTwo($request): void
    {
        if ($request->filled('reason')) {
            $request->session()->put('cur-reg.form-reason', $request->input('reason'));
        }
        if ($request->filled('username')) {
            $request->session()->put('cur-reg.form-username', $request->input('username'));
        }
        if ($request->filled('email')) {
            $request->session()->put('cur-reg.form-email', $request->input('email'));
        }
        $this->validate($request, [
            'username' => [
                'required',
                'min:2',
                'max:30',
                $this->uniqueApplication('username'),
                'unique:users',
                new ValidUsername,
                new NotRegistrationBlocked('username'),
            ],
            'email' => [
                'required',
                'string',
                app()->environment() === 'production' ? 'email:rfc,dns,spoof' : 'email',
                'max:255',
                'unique:users',
                $this->uniqueApplication('email'),
                function ($attribute, $value, $fail) {
                    $banned = EmailService::isBanned($value);
                    if ($banned) {
                        return $fail('Email is invalid.');
                    }
                },
                new NotRegistrationBlocked('email'),
            ],
            'password' => 'required|min:8',
            'password_confirmation' => 'required|same:password',
            'reason' => 'required|min:20|max:1000',
            'agree' => 'required|accepted',
        ]);
        $request->session()->put('cur-reg.form-email', $request->input('email'));
        $request->session()->put('cur-reg.form-password', Hash::make($request->input('password')));
    }

    protected function ageGate(Request $request): ValidatorContract
    {
        $minAge = (int) config('pixelfed.min_registration_age', 16);
        $invalid = 'Enter a valid date of birth.';

        return Validator::make($request->only('dob'), [
            'dob' => [
                'required',
                'date_format:Y-m-d',
                'after:'.now()->subYears(120)->toDateString(),
                'before_or_equal:'.now()->subYears($minAge)->toDateString(),
            ],
        ], [
            'dob.required' => 'Enter your date of birth to continue.',
            'dob.date_format' => $invalid,
            'dob.after' => $invalid,
            'dob.before_or_equal' => "You must be at least {$minAge} years old to join this server.",
        ]);
    }

    protected function restart(): RedirectResponse
    {
        return redirect('/auth/sign_up')->withErrors([
            'step' => 'Your sign up session expired. Please start again.',
        ]);
    }

    protected function stepThree($request): void
    {
        $this->validate($request, [
            'email' => [
                'required',
                'string',
                app()->environment() === 'production' ? 'email:rfc,dns,spoof' : 'email',
                'max:255',
                'unique:users',
                $this->uniqueApplication('email'),
                function ($attribute, $value, $fail) {
                    $banned = EmailService::isBanned($value);
                    if ($banned) {
                        return $fail('Email is invalid.');
                    }
                },
                new NotRegistrationBlocked('email'),
            ],
        ]);
        CuratedOnboardingService::releaseClosedUnverified($request->email, $request->session()->get('cur-reg.form-username'));
        $cr = new CuratedRegister;
        $cr->email = $request->email;
        $cr->username = $request->session()->get('cur-reg.form-username');
        $cr->password = $request->session()->get('cur-reg.form-password');
        $cr->ip_address = $request->ip();
        $cr->reason_to_join = $request->session()->get('cur-reg.form-reason');
        $cr->verify_code = Str::random(40);
        $cr->save();

        Mail::to($cr->email)->send(new CuratedRegisterConfirmEmail($cr));
    }

    protected function uniqueApplication(string $column): Unique
    {
        return Rule::unique('curated_registers', $column)->where(
            fn ($query) => $query->where(fn ($q) => $q->where('is_closed', false)->orWhereNotNull('email_verified_at'))
        );
    }
}
