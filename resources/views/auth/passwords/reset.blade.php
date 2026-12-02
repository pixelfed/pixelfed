@extends('layouts.auth')

@php
    $resetEmail = $email ?? old('email');
    $minPassword = (int) config('pixelfed.min_password_length', 8);
@endphp

@section('title', __('auth.reset'))

@section('content')
    <x-auth.heading :title="__('Choose a new password')">
        @if ($resetEmail)
            {{ __('For') }} <span class="font-semibold text-ink">{{ $resetEmail }}</span>
        @endif
    </x-auth.heading>

    <x-auth.errors :except="$resetEmail ? ['password', 'password_confirmation'] : ['email', 'password', 'password_confirmation']" />

    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        @if ($resetEmail)
            <input type="hidden" name="email" value="{{ $resetEmail }}">
            <input type="email" value="{{ $resetEmail }}" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true" readonly>
        @else
            <x-auth.input
                name="email"
                type="email"
                :label="__('auth.emailAddress')"
                autocomplete="username"
                required
                autofocus
            />
        @endif

        <x-auth.password
            :label="__('New password')"
            :hint="__('At least :count characters.', ['count' => $minPassword])"
            autocomplete="new-password"
            minlength="{{ $minPassword }}"
            required
            :autofocus="(bool) $resetEmail"
        />

        <x-auth.password
            name="password_confirmation"
            id="password-confirm"
            :label="__('auth.confirm-password')"
            autocomplete="new-password"
            required
        />

        <x-captcha surface="password_reset" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('auth.reset') }}</x-auth.button>
    </form>
@endsection

@section('after')
    <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.backLogin') }}</a>
@endsection
