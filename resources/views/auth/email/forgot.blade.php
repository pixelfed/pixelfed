@extends('layouts.auth')

@section('title', __('Forgot email'))

@section('content')
    <x-auth.heading :title="__('Forgot your email?')">
        {{ __('Enter your username and we will send a reminder to the email address on your account.') }}
    </x-auth.heading>

    @if (session('status'))
        <x-auth.alert tone="success">{{ session('status') }}</x-auth.alert>
    @endif

    <x-auth.errors :except="['username']" />

    <form method="POST" action="{{ route('email.forgot') }}" class="flex flex-col gap-5">
        @csrf

        <x-auth.input
            name="username"
            :label="__('auth.username')"
            autocomplete="username"
            autocapitalize="off"
            spellcheck="false"
            minlength="2"
            maxlength="30"
            required
            autofocus
        />

        <x-captcha surface="forgot_email" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send reminder') }}</x-auth.button>
    </form>

    <p class="mt-5 text-center text-small">
        <a href="{{ route('password.request') }}" class="font-semibold text-accent hover:underline">{{ __('auth.forgot') }}</a>
    </p>
@endsection

@section('after')
    <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.backLogin') }}</a>
@endsection
