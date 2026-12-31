@extends('layouts.auth')

@php
    $domain = config('pixelfed.domain.app');
    $minPassword = (int) config('pixelfed.min_password_length', 8);
    $problem = [
        'invalid' => [__("This invite isn't valid"), __('Check that you copied the whole link. Invite links are case sensitive.')],
        'expired' => [__('This invite has expired'), __('Ask the admins of :domain for a new invite.', ['domain' => $domain])],
        'used' => [__('This invite has been used up'), __('Ask the admins of :domain for a new invite.', ['domain' => $domain])],
    ][$state] ?? null;
    $heading = __("You're invited to join :domain", ['domain' => $domain]);
@endphp

@section('title', $problem ? $problem[0] : __('Join :domain', ['domain' => $domain]))

@section('content')
    @if ($problem)
        <div class="flex flex-col items-center text-center">
            <span class="mb-6 flex size-16 items-center justify-center rounded-full bg-tile" aria-hidden="true">
                <x-auth.icon name="alert-circle-outline" class="size-8" />
            </span>
            <x-auth.heading :title="$problem[0]" class="items-center">{{ $problem[1] }}</x-auth.heading>
            <x-auth.button href="/">{{ __('Go to :name', ['name' => config_cache('app.name') ?: 'Pixelfed']) }}</x-auth.button>
        </div>
    @else
        <x-auth.heading :title="$heading">
            {{ __('Create your account to get started.') }}
        </x-auth.heading>

        @if (filled($invite->message))
            <figure class="mb-6 rounded-2xl bg-tile px-4 py-4">
                <figcaption class="mb-1.5 text-caption font-semibold text-mute">{{ __('Message from the admins') }}</figcaption>
                <blockquote class="text-[15px] leading-[1.5] break-words whitespace-pre-wrap">{{ $invite->message }}</blockquote>
            </figure>
        @endif

        <x-auth.errors :except="['name', 'username', 'email', 'password']" />

        <form method="POST" action="{{ url('/auth/invite/a/'.rawurlencode($code)) }}" class="flex flex-col gap-5">
            @csrf
            @honeypot

            <x-auth.input
                name="name"
                :label="__('Display name')"
                :hint="__('Optional')"
                autocomplete="name"
                maxlength="{{ (int) config('pixelfed.max_name_length', 30) }}"
                autofocus
            />

            <x-auth.input
                name="username"
                :label="__('auth.username')"
                :suffix="'@'.$domain"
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

            <p class="text-small leading-[1.45] text-mute [&_a]:font-semibold [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2">{!! __('auth.terms') !!}</p>

            <x-auth.button>{{ __('auth.register') }}</x-auth.button>
        </form>
    @endif
@endsection

@section('after')
    {{ __('Already have an account?') }} <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.login') }}</a>
@endsection
