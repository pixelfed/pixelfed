@extends('layouts.auth')

@php
    $mastodon = config('remote-auth.mastodon.enabled') && (
        config_cache('pixelfed.open_registration') || config('remote-auth.mastodon.ignore_closed_state')
    );
    $oidc = (bool) config('remote-auth.oidc.enabled');
    $canRegister = (bool) config_cache('pixelfed.open_registration') || (bool) config_cache('instance.curated_registration.enabled');
    $backup = ($mode ?? 'totp') === 'backup';
    $showChange = ($changeEmail ?? false) || $errors->has('email');
    $adding = $adding ?? false;
@endphp

@section('title')
    @if ($step === '2fa')
        {{ __('frontend.auth.login.twoFactor.title') }}
    @elseif ($step === 'verify')
        {{ __('frontend.auth.login.verify.title') }}
    @elseif ($adding)
        {{ __('frontend.auth.login.add.title') }}
    @else
        {{ __('frontend.auth.login.title') }}
    @endif
@endsection

@section('content')
    @if ($step === '2fa')
        <x-auth.heading :title="__('frontend.auth.login.twoFactor.title')">
            {{ $backup ? __('frontend.auth.login.twoFactor.backupIntro') : __('frontend.auth.login.twoFactor.totpIntro') }}
        </x-auth.heading>
    @elseif ($step === 'verify')
        <x-auth.heading :title="__('frontend.auth.login.verify.title')">
            {{ __('frontend.auth.login.verify.sentTo') }} <span class="font-semibold text-ink">{{ $pendingUser->email }}</span>. {{ __('frontend.auth.login.verify.openIt') }}
        </x-auth.heading>
    @elseif ($adding)
        <x-auth.heading :title="__('frontend.auth.login.add.title')">
            {{ __('frontend.auth.login.add.signedInAs') }} <span class="font-semibold text-ink">{{ '@'.$currentUser?->username }}</span>. {{ __('frontend.auth.login.add.switchHint', ['domain' => config('pixelfed.domain.app')]) }}
        </x-auth.heading>
    @else
        <x-auth.heading :title="__('frontend.auth.login.title')">
            @if ($returnTo)
                {{ __('frontend.auth.login.continueTo') }} <span class="font-semibold text-ink">{{ $returnTo }}</span>
            @endif
        </x-auth.heading>
    @endif

    @if (session('status'))
        <x-auth.alert tone="success">{{ session('status') }}</x-auth.alert>
    @endif

    @if ($step === 'verify' && $errors->has('verify'))
        <x-auth.alert tone="error">{{ $errors->first('verify') }}</x-auth.alert>
    @elseif ($step === 'credentials')
        <x-auth.errors :except="['email', 'password']" />
    @endif

    @if ($step === '2fa')
        <form method="POST" action="{{ route('login.2fa') }}" class="flex flex-col gap-5">
            @csrf
            <input type="hidden" name="mode" value="{{ $backup ? 'backup' : 'totp' }}">

            @if ($backup)
                <x-auth.input
                    name="code"
                    :label="__('frontend.auth.login.twoFactor.backupCode')"
                    :value="''"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    maxlength="32"
                    required
                    autofocus
                />
            @else
                <x-auth.input
                    name="code"
                    :label="__('frontend.auth.login.twoFactor.authCode')"
                    :value="''"
                    data-otp
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9]*"
                    maxlength="6"
                    placeholder="000000"
                    class="h-16 text-center indent-[0.4em] font-display text-[28px] tracking-[0.4em] tabular-nums"
                    required
                    autofocus
                />
            @endif

            <x-auth.button>{{ __('frontend.auth.login.twoFactor.verify') }}</x-auth.button>
        </form>

        <p class="mt-5 text-center text-small">
            @if ($backup)
                <a href="{{ route('login', ['step' => '2fa']) }}" class="font-semibold text-accent hover:underline">{{ __('frontend.auth.login.twoFactor.useApp') }}</a>
            @else
                <a href="{{ route('login', ['step' => '2fa', 'mode' => 'backup']) }}" class="font-semibold text-accent hover:underline">{{ __('frontend.auth.login.twoFactor.useBackup') }}</a>
            @endif
        </p>
    @elseif ($step === 'verify')
        <div class="flex flex-col gap-3">
            <x-auth.button :href="route('login.verify.continue')">{{ __('frontend.auth.login.verify.done') }}</x-auth.button>

            <form method="POST" action="{{ route('login.verify.resend') }}">
                @csrf
                <x-auth.button variant="secondary">{{ __('frontend.auth.login.verify.resend') }}</x-auth.button>
            </form>
        </div>

        @if ($showChange)
            <form method="POST" action="{{ route('login.verify.email') }}" class="mt-7 flex flex-col gap-4 border-t border-line pt-6">
                @csrf
                <x-auth.input
                    name="email"
                    type="email"
                    id="newEmail"
                    :label="__('frontend.auth.login.verify.newEmail')"
                    autocomplete="email"
                    required
                    autofocus
                />
                <div class="flex items-center gap-3">
                    <x-auth.button class="flex-1">{{ __('frontend.auth.login.verify.update') }}</x-auth.button>
                    <a href="{{ route('login', ['step' => 'verify']) }}" class="px-4 text-small font-semibold text-mute hover:text-ink">{{ __('frontend.auth.login.cancel') }}</a>
                </div>
            </form>
        @else
            <p class="mt-5 text-center text-small">
                <a href="{{ route('login', ['step' => 'verify', 'change' => 1]) }}" class="font-semibold text-accent hover:underline">{{ __('frontend.auth.login.verify.wrongEmail') }}</a>
            </p>
        @endif
    @elseif ($adding && ($addingFull ?? false))
        <x-auth.alert tone="error">{{ __('frontend.auth.login.add.limit', ['count' => \App\Services\Auth\LinkedAccountService::MAX]) }}</x-auth.alert>
        <x-auth.button href="/" variant="secondary">{{ __('frontend.auth.login.add.back') }}</x-auth.button>
    @else
        <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-5">
            @csrf

            <x-auth.input
                name="email"
                type="email"
                :label="__('frontend.auth.login.email')"
                :value="old('email', $prefillEmail ?? null)"
                data-prefill-email
                autocomplete="username"
                required
                autofocus
            >
                @if (config('security.forgot-email.enabled'))
                    <x-slot:aside>
                        <a href="{{ route('email.forgot') }}" class="text-small font-semibold text-accent hover:underline">{{ __('frontend.auth.login.forgotEmail') }}</a>
                    </x-slot:aside>
                @endif
            </x-auth.input>

            <x-auth.password :label="__('frontend.auth.login.password')" autocomplete="current-password" required>
                <x-slot:aside>
                    <a href="{{ route('password.request') }}" class="text-small font-semibold text-accent hover:underline">{{ __('frontend.auth.login.forgotPassword') }}</a>
                </x-slot:aside>
            </x-auth.password>

            <x-auth.checkbox name="remember" :checked="old('remember')">{{ __('frontend.auth.login.remember') }}</x-auth.checkbox>

            <x-captcha surface="login" wrapperClass="flex justify-center" />

            <x-auth.button>{{ $adding ? __('frontend.auth.login.add.submit') : __('frontend.auth.login.submit') }}</x-auth.button>
        </form>

        @if ($adding)
            <p class="mt-5 text-center text-small">
                <a href="/" class="font-semibold text-accent hover:underline" data-add-account-cancel>{{ __('frontend.auth.login.cancel') }}</a>
            </p>
        @elseif ($mastodon || $oidc)
            <x-auth.divider>{{ __('frontend.auth.login.or') }}</x-auth.divider>

            <div class="flex flex-col gap-3">
                @if ($mastodon)
                    <x-auth.button variant="mastodon" href="/auth/mastodon/start">
                        <x-auth.icon name="logo-mastodon" class="size-5" />
                        {{ __('frontend.auth.login.mastodon') }}
                    </x-auth.button>
                @endif

                @if ($oidc)
                    <x-auth.button variant="quiet" href="/auth/oidc/start">{{ __('frontend.auth.login.sso') }}</x-auth.button>
                @endif
            </div>
        @endif
    @endif

    @if ($pendingUser)
        <div class="mt-7 flex items-center justify-between gap-3 border-t border-line pt-5 text-small">
            <span class="min-w-0 truncate text-mute">{{ __('frontend.auth.login.signingInAs') }} <span class="font-semibold text-ink">{{ '@'.$pendingUser->username }}</span></span>
            <a href="{{ route('login.cancel') }}" class="shrink-0 font-semibold text-accent hover:underline">{{ __('frontend.auth.login.useDifferentAccount') }}</a>
        </div>
    @endif
@endsection

@if ($step === 'credentials' && $canRegister && ! $adding)
    @section('after')
        {{ __('frontend.auth.login.newHere') }} <a href="/register" class="font-semibold text-ink hover:underline">{{ __('frontend.auth.login.createAccount') }}</a>
    @endsection
@endif
