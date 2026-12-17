@extends('layouts.auth')

@php
    $parent = $pc->parent;
    $minPassword = (int) config('pixelfed.min_password_length', 8);
@endphp

@section('title', __('auth.registerTitle'))

@section('content')
    <x-auth.heading :title="__('auth.registerTitle')">
        {{ __('A parent or guardian set up this account for you. They can see and change its settings.') }}
    </x-auth.heading>

    <a href="{{ $parent->url() }}" target="_blank" rel="noopener" class="mb-6 flex items-center gap-3 rounded-2xl bg-tile px-4 py-3 hover:bg-screen">
        <img src="{{ $parent->avatarUrl() }}" alt="" width="40" height="40" class="size-10 shrink-0 rounded-full bg-screen object-cover">
        <span class="min-w-0">
            <span class="block text-caption text-mute">{{ __('Invited by') }}</span>
            <span class="block truncate text-[15px] font-semibold">{{ '@'.$parent->username }}</span>
        </span>
    </a>

    <x-auth.errors :except="['name', 'username', 'password', 'agecheck']" />

    <form method="POST" action="{{ request()->url() }}" class="flex flex-col gap-5">
        @csrf
        @honeypot

        <div class="flex flex-col gap-1.5">
            <span class="text-small font-semibold text-mute">{{ __('auth.emailAddress') }}</span>
            <span class="flex h-12 items-center truncate rounded-xl bg-tile px-3.5 text-[15px]">{{ $pc->email }}</span>
        </div>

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
            :suffix="'@'.config('pixelfed.domain.app')"
            :hint="__('Letters and numbers, plus one dash, period or underscore.')"
            autocomplete="username"
            autocapitalize="off"
            spellcheck="false"
            minlength="2"
            maxlength="30"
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
@endsection
