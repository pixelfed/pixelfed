@extends('layouts.auth')

@php
    $mastodon = config('remote-auth.mastodon.enabled') && config_cache('pixelfed.open_registration');
    $minPassword = (int) config('pixelfed.min_password_length', 8);
@endphp

@section('title', __('frontend.auth.register.title'))

@section('content')
    <x-auth.heading :title="__('frontend.auth.register.title')">
        {{ __('frontend.auth.register.intro') }}
    </x-auth.heading>

    <x-auth.errors :except="['name', 'username', 'email', 'password', 'agecheck']" />

    <form method="POST" action="{{ route('register') }}" class="flex flex-col gap-5">
        @csrf
        @honeypot

        <x-auth.input
            name="name"
            :label="__('frontend.auth.register.name')"
            autocomplete="name"
            maxlength="{{ (int) config('pixelfed.max_name_length', 30) }}"
            autofocus
        />

        <x-auth.input
            name="username"
            :label="__('frontend.auth.register.username')"
            :hint="__('frontend.auth.register.usernameHint')"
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
            :label="__('frontend.auth.register.email')"
            autocomplete="email"
            required
        />

        <x-auth.password
            :label="__('frontend.auth.register.password')"
            :hint="__('frontend.auth.register.passwordHint', ['count' => $minPassword])"
            autocomplete="new-password"
            minlength="{{ $minPassword }}"
            required
        />

        <x-auth.password
            name="password_confirmation"
            id="password-confirm"
            :label="__('frontend.auth.register.confirmPassword')"
            autocomplete="new-password"
            required
        />

        <div class="flex flex-col gap-1.5">
            <x-auth.checkbox name="agecheck" value="true" :checked="old('agecheck')" required>{{ __('frontend.auth.register.age', ['age' => (int) config('pixelfed.min_registration_age', 16)]) }}</x-auth.checkbox>
            @error('agecheck')
                <p class="text-caption text-like">{{ $message }}</p>
            @enderror
        </div>

        <x-captcha surface="register" wrapperClass="flex justify-center" />

        <p class="text-small leading-[1.45] text-mute [&_a]:font-semibold [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2">{{ __('frontend.auth.register.terms.before') }}
            <a href="{{ route('site.terms') }}">{{ __('frontend.auth.register.terms.termsLink') }}</a>
            {{ __('frontend.auth.register.terms.and') }}
            <a href="{{ route('site.privacy') }}">{{ __('frontend.auth.register.terms.privacyLink') }}</a>.</p>

        <x-auth.button>{{ __('frontend.auth.register.submit') }}</x-auth.button>
    </form>

    @if ($mastodon)
        <x-auth.divider>{{ __('frontend.auth.register.or') }}</x-auth.divider>
        <x-auth.button variant="mastodon" href="/auth/mastodon/start">
            <x-auth.icon name="logo-mastodon" class="size-5" />
            {{ __('frontend.auth.register.mastodon') }}
        </x-auth.button>
    @endif
@endsection

@section('after')
    {{ __('frontend.auth.register.haveAccount') }} <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('frontend.auth.register.logIn') }}</a>
@endsection
