@extends('layouts.auth')

@php
    $user = request()->user();
    $remaining = max(\App\Http\Controllers\AccountController::SUDO_MODE_MAX_ATTEMPTS - (int) session('sudoModeAttempts', 0), 0);
    $passwordError = $errors->first('password') ?: null;
    if ($passwordError && $remaining > 0) {
        $passwordError .= ' '.trans_choice('{1} :count attempt left before you are logged out.|[2,*] :count attempts left before you are logged out.', $remaining);
    }
@endphp

@section('title', __('Confirm your password'))

@section('content')
    <x-auth.heading :title="__('Confirm your password')">
        {{ __('This is a sensitive action. Enter your password to continue, and we will not ask again for a little while.') }}
    </x-auth.heading>

    <div class="mb-6 flex items-center gap-3 rounded-2xl bg-tile px-4 py-3">
        <img src="{{ $user->profile?->avatarUrl() ?? url('/storage/avatars/default.jpg') }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-full bg-screen object-cover">
        <div class="min-w-0">
            <p class="truncate text-[15px] font-semibold">{{ $user->name ?: $user->username }}</p>
            <p class="truncate text-small text-mute">{{ '@'.$user->username }}</p>
        </div>
    </div>

    <form method="POST" action="{{ url('/i/auth/sudo') }}" class="flex flex-col gap-5">
        @csrf

        <x-auth.password
            :label="__('auth.password')"
            :error="$passwordError"
            autocomplete="current-password"
            required
            autofocus
        />

        <x-auth.button>{{ __('Continue') }}</x-auth.button>
    </form>
@endsection

@section('after')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        {{ __('Not you?') }} <button type="submit" class="font-semibold text-ink hover:underline">{{ __('Log out') }}</button>
    </form>
@endsection
