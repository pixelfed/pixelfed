@extends('layouts.auth')

@php
    $mastodon = config('remote-auth.mastodon.enabled') && config_cache('pixelfed.open_registration');
    $minPassword = (int) config('pixelfed.min_password_length', 8);
@endphp

@section('title', __('auth.registerTitle'))

@section('content')
    <x-auth.heading :title="__('auth.registerTitle')">
        {{ __('Share photos and videos, and follow people across the fediverse.') }}
    </x-auth.heading>

    <x-auth.errors :except="['name', 'username', 'email', 'password', 'agecheck']" />

    <form method="POST" action="{{ route('register') }}" class="flex flex-col gap-5">
        @csrf
        @honeypot

        <x-auth.input
            name="name"
            :label="__('auth.name')"
            autocomplete="name"
            maxlength="{{ (int) config('pixelfed.max_name_length', 30) }}"
            autofocus
        />

        <x-auth.input
            name="username"
            :label="__('auth.username')"
            :hint="__('Letters and numbers, plus one dash, period or underscore.')"
            autocomplete="username"
            autocapitalize="off"
            spellcheck="false"
            minlength="2"
            maxlength="30"
            required
        />

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            autocomplete="email"
            required
        />

        <x-auth.password
            :label="__('auth.password')"
            :hint="__('At least :count characters.', ['count' => $minPassword])"
            autocomplete="new-password"
            minlength="{{ $minPassword }}"
            required
        />

        <x-auth.password
            name="password_confirmation"
            id="password-confirm"
            :label="__('auth.confirm-password')"
            autocomplete="new-password"
            required
        />

        <div class="flex flex-col gap-1.5">
            <x-auth.checkbox name="agecheck" value="true" :checked="old('agecheck')" required>{{ __('auth.age') }}</x-auth.checkbox>
            @error('agecheck')
                <p class="text-caption text-like">{{ $message }}</p>
            @enderror
        </div>

        <x-captcha surface="register" wrapperClass="flex justify-center" />

        <p class="text-small leading-[1.45] text-mute [&_a]:font-semibold [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2">{!! __('auth.terms') !!}</p>

        <x-auth.button>{{ __('auth.register') }}</x-auth.button>
    </form>

    @if ($mastodon)
        <x-auth.divider>{{ __('or') }}</x-auth.divider>
        <x-auth.button variant="mastodon" href="/auth/mastodon/start">
            <x-auth.icon name="logo-mastodon" class="size-5" />
            {{ __('auth.signInMastodon') }}
        </x-auth.button>
    @endif
@endsection

@section('after')
    {{ __('Already have an account?') }} <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.login') }}</a>
@endsection
