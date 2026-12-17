@extends('layouts.auth')

@php
    $domain = config('pixelfed.domain.app');
    $open = $appeal['open'];
    $last = $appeal['last'];
    $summary = 'flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-xl text-[15px] font-semibold [&::-webkit-details-marker]:hidden';
@endphp

@section('title', __('Account suspended'))

@section('notice', '1')

@section('content')
    @if (session('status'))
        <x-auth.alert tone="success">{{ session('status') }}</x-auth.alert>
    @endif

    <header class="mb-6 flex flex-col gap-3" data-suspension>
        <span class="flex size-[52px] items-center justify-center rounded-full bg-tile">
            <x-auth.icon name="lock-closed-outline" class="size-6" width="24" height="24" />
        </span>
        <h1 class="font-display text-title">{{ __('Your account is suspended') }}</h1>
        <p class="text-[15px] text-mute">
            {{ __('Since :date', ['date' => $suspension->created_at?->toFormattedDateString()]) }} ·
            @if ($suspension->ends_at)
                {{ __('Lifts on :date', ['date' => $suspension->ends_at->toFormattedDateString()]) }}
            @else
                {{ __('Until the team lifts it') }}
            @endif
        </p>
    </header>

    @if ($suspension->reason)
        <section class="mb-6 flex flex-col gap-1 rounded-2xl bg-tile px-4 py-3.5" data-suspension-reason>
            <h2 class="text-caption font-semibold tracking-[0.02em] text-mute uppercase">{{ __('Reason from the :domain team', ['domain' => $domain]) }}</h2>
            <p class="text-[15px] leading-[1.45] break-words whitespace-pre-line">{{ $suspension->reason }}</p>
        </section>
    @endif

    <ul class="mb-7 flex flex-col gap-3.5">
        @foreach ([
            ['eye-off-outline', __('Your profile and posts are hidden'), __('People here and on other servers can\'t see them right now.')],
            ['archive-outline', __('Nothing has been deleted'), __('Your photos, posts and messages are kept while this is reviewed.')],
            ['ban-outline', __('Posting is paused'), __('You can\'t post, comment, follow or send messages.')],
        ] as [$icon, $title, $text])
            <li class="flex items-start gap-3.5">
                <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-tile">
                    <x-auth.icon :name="$icon" class="size-[17px]" width="17" height="17" />
                </span>
                <span class="flex flex-col gap-0.5 pt-px">
                    <span class="text-[15px] font-semibold">{{ $title }}</span>
                    <span class="text-small leading-[1.4] text-mute">{{ $text }}</span>
                </span>
            </li>
        @endforeach
    </ul>

    <section class="flex flex-col gap-3 border-t border-line pt-6" data-suspension-appeal>
        @if ($open)
            <span class="inline-flex h-7 items-center gap-1.5 self-start rounded-full bg-tile px-3 text-caption font-semibold">
                <x-auth.icon name="time-outline" class="size-3.5" width="14" height="14" />
                {{ __('Appeal sent :date', ['date' => $open->created_at?->toFormattedDateString()]) }}
            </span>
            <p class="text-[15px] leading-[1.45]">
                @if ($email)
                    {{ __('The team will look at it and email you at :email.', ['email' => $email]) }}
                @else
                    {{ __('The team will look at it. Check back here for the decision.') }}
                @endif
            </p>
            <blockquote class="rounded-2xl border border-line px-4 py-3 text-small leading-[1.45] break-words whitespace-pre-line text-ink-soft">{{ $open->message }}</blockquote>
        @elseif ($appeal['can'])
            <form method="post" action="/i/suspended/appeal" class="flex flex-col gap-3">
                @csrf
                <h2 class="text-[17px] font-semibold">{{ __('Ask the team to look again') }}</h2>
                @if ($last && $last->status === \App\Models\AccountSuspensionAppeal::DISMISSED)
                    <p class="text-small text-mute">{{ __('The team kept the suspension after your last appeal. You can send another one.') }}</p>
                @endif
                <x-auth.textarea
                    name="message"
                    :label="__('Your appeal')"
                    rows="5"
                    :max="$messageMax"
                    :hint="__('You can send one appeal at a time. We\'ll email you the decision.')"
                    :placeholder="__('Explain what happened and why the suspension should be lifted')"
                    required
                />
                <x-auth.button>{{ __('Send appeal') }}</x-auth.button>
            </form>
        @elseif ($appeal['next_at'])
            <h2 class="text-[17px] font-semibold">{{ __('Your appeal was reviewed') }}</h2>
            <p class="text-[15px] leading-[1.45]">
                {{ __('The team kept the suspension on :date. You can appeal again after :next.', [
                    'date' => $last?->handled_at?->toFormattedDateString(),
                    'next' => $appeal['next_at']->toFormattedDateString(),
                ]) }}
            </p>
        @else
            <p class="text-[15px] leading-[1.45] text-mute">{{ __('Appeals are turned off for this suspension.') }}</p>
        @endif
    </section>

    <div class="mt-6 flex flex-col border-t border-line pt-3">
        <details class="group/export" @if ($errors->has('export_password')) open @endif>
            <summary class="{{ $summary }}">
                <x-auth.icon name="download-outline" class="size-[18px]" width="18" height="18" />
                {{ __('Download your data') }}
            </summary>
            <form method="post" action="/i/suspended/export" class="flex flex-col gap-3 pt-1 pb-4" data-download>
                @csrf
                <p class="text-small text-mute">{{ __('Enter your password, then pick what to download. Each file is JSON.') }}</p>
                <x-auth.password name="export_password" :label="__('Password')" autocomplete="current-password" />
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($exports as $type => $label)
                        <button type="submit" name="type" value="{{ $type }}" class="inline-flex h-11 items-center justify-center rounded-full bg-tile px-4 text-[15px] font-semibold">
                            {{ __($label) }}
                        </button>
                    @endforeach
                </div>
            </form>
        </details>

        @if ($rules)
            <details>
                <summary class="{{ $summary }}">
                    <x-auth.icon name="document-text-outline" class="size-[18px]" width="18" height="18" />
                    {{ __('Server rules') }}
                </summary>
                <ol class="flex list-decimal flex-col gap-2 pb-4 pl-6 text-[15px] leading-[1.45]">
                    @foreach ($rules as $rule)
                        <li>{{ $rule }}</li>
                    @endforeach
                </ol>
            </details>
        @endif

        @if ($canDelete)
            <details @if ($errors->has('delete_password') || $errors->has('confirm')) open @endif>
                <summary class="{{ $summary }} text-like">
                    <x-auth.icon name="trash-outline" class="size-[18px]" width="18" height="18" />
                    {{ __('Delete your account') }}
                </summary>
                <form method="post" action="/i/suspended/delete" class="flex flex-col gap-3 pt-1 pb-4">
                    @csrf
                    <p class="text-small leading-[1.45] text-mute">
                        {{ __('Your account, posts and media are deleted :days days after you ask. You can\'t sign in again, and this can\'t be undone.', ['days' => $deleteDays]) }}
                    </p>
                    <x-auth.password name="delete_password" :label="__('Password')" autocomplete="current-password" />
                    <x-auth.checkbox name="confirm">{{ __('I understand my account will be deleted') }}</x-auth.checkbox>
                    @error('confirm')
                        <span class="text-caption text-like">{{ $message }}</span>
                    @enderror
                    <x-auth.button variant="danger">{{ __('Delete my account') }}</x-auth.button>
                </form>
            </details>
        @endif
    </div>

    <form method="post" action="/logout" class="mt-5">
        @csrf
        <x-auth.button variant="secondary">{{ __('Sign out') }}</x-auth.button>
    </form>
@endsection
