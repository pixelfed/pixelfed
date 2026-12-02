@extends('layouts.auth')

@php
    $emailError = $errors->first('email');
    $generic = $emailError === __('passwords.user');
@endphp

@section('title', __('auth.reset'))

@section('content')
    <x-auth.heading :title="__('auth.reset')">
        {{ __('Enter the email address on your account and we will send you a link to reset your password.') }}
    </x-auth.heading>

    @if (session('status') || $generic)
        <x-auth.alert tone="success">{{ session('status') ?? $emailError }}</x-auth.alert>
    @endif

    <x-auth.errors :except="['email']" />

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
        @csrf

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            :error="$generic ? '' : null"
            autocomplete="email"
            required
            autofocus
        />

        <x-captcha surface="forgot_password" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('auth.sendReset') }}</x-auth.button>
    </form>

    @if (config('security.forgot-email.enabled'))
        <p class="mt-5 text-center text-small">
            <a href="{{ route('email.forgot') }}" class="font-semibold text-accent hover:underline">{{ __('auth.forgotEmail') }}</a>
        </p>
    @endif
@endsection

@section('after')
    <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.backLogin') }}</a>
@endsection
