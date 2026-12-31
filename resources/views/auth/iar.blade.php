@extends('layouts.auth')

@section('title', __('Join :name', ['name' => config_cache('app.name') ?: 'Pixelfed']))

@section('content')
    <x-auth.heading :title="__('Join :name', ['name' => config_cache('app.name') ?: 'Pixelfed'])">
        {{ __("Enter your email and we'll send you a code to continue signing up in the app.") }}
    </x-auth.heading>

    <x-auth.errors :except="['email']" />

    <form method="POST" action="/i/app-email-verify" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="redirect_uri" value="{{ old('redirect_uri', $redirectUri) }}">

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            autocomplete="email"
            required
            autofocus
        />

        <x-captcha surface="register" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send verification code') }}</x-auth.button>
    </form>

    @if ($errors->any())
        <p class="mt-5 text-center text-small text-mute">
            {{ __('Already asked for a code?') }} <a href="{{ $resendUrl }}" class="font-semibold text-accent hover:underline">{{ __('Resend it') }}</a>
        </p>
    @endif
@endsection
