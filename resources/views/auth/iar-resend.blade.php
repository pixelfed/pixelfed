@extends('layouts.auth')

@php
    $prefill = request()->filled('email') ? rawurldecode((string) request()->input('email')) : null;
    $startUrl = '/i/app-email-verify'.(old('redirect_uri', $redirectUri) ? '?'.http_build_query(['redirect_uri' => old('redirect_uri', $redirectUri)]) : '');
@endphp

@section('title', __('Resend verification code'))

@section('content')
    <x-auth.heading :title="__('Resend verification code')">
        {{ __("Enter your email and we'll send you another code.") }}
    </x-auth.heading>

    <x-auth.errors :except="['email']" />

    <form method="POST" action="/i/app-email-resend" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="redirect_uri" value="{{ old('redirect_uri', $redirectUri) }}">

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            :value="old('email', $prefill)"
            autocomplete="email"
            required
            autofocus
        />

        <x-captcha surface="register" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send verification code') }}</x-auth.button>
    </form>

    @if ($errors->any())
        <p class="mt-5 text-center text-small text-mute">
            {{ __('Need to start over?') }} <a href="{{ $startUrl }}" class="font-semibold text-accent hover:underline">{{ __('Send a new request') }}</a>
        </p>
    @endif
@endsection
