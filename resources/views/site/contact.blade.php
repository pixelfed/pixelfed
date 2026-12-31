@extends('layouts.docs')

@php
    $email = config('instance.email');
    $form = (bool) config('instance.contact.enabled');
@endphp

@section('title', __('site.contact-us'))
@section('eyebrow', config('pixelfed.domain.app'))
@section('description', __('Contact the admins of :domain.', ['domain' => config('pixelfed.domain.app')]))

@section('content')
<div class="flex flex-col gap-8">
    @if ($email)
        <div class="flex flex-col gap-1">
            <h2 class="font-display text-title-sm">{{ __('Email') }}</h2>
            <p class="text-[15px] text-ink-soft">{{ __('You can email the admins at') }} <a href="mailto:{{ $email }}" class="font-semibold text-accent">{{ $email }}</a>.</p>
        </div>
    @endif

    @if ($form)
        <div class="flex flex-col gap-4">
            <h2 class="font-display text-title-sm">{{ __('Send a message') }}</h2>
            @auth
                <form method="POST" action="/site/contact" class="flex flex-col gap-5">
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label for="contact-message" class="text-[15px] font-semibold">{{ __('site.Message') }}</label>
                        <textarea
                            id="contact-message"
                            name="message"
                            rows="6"
                            minlength="5"
                            maxlength="500"
                            required
                            aria-describedby="contact-message-hint{{ $errors->has('message') ? ' contact-message-error' : '' }}"
                            @class([
                                'w-full resize-y rounded-2xl border-[1.5px] bg-surface px-4 py-3 text-[16px] leading-[1.45] outline-none focus:border-ink',
                                'border-like' => $errors->has('message'),
                                'border-edge' => ! $errors->has('message'),
                            ])
                        >{{ old('message') }}</textarea>
                        <p id="contact-message-hint" class="text-small text-mute">{{ __('Up to 500 characters.') }}</p>
                        @error('message')
                            <p id="contact-message-error" class="text-small font-semibold text-like">{{ $message }}</p>
                        @enderror
                    </div>
                    <label class="flex items-start gap-3 text-[15px]">
                        <input type="checkbox" name="request_response" class="mt-0.5 size-5 shrink-0 accent-ink" @checked(old('request_response'))>
                        <span>{{ __('site.request_response_from_admins') }}</span>
                    </label>
                    <div>
                        <button type="submit" class="inline-flex h-12 items-center justify-center rounded-full bg-primary px-7 text-[16px] font-semibold text-bg">{{ __('Send message') }}</button>
                    </div>
                </form>
            @else
                <p class="text-[15px] text-ink-soft">
                    <a href="/login?next={{ urlencode('/site/contact') }}" class="font-semibold text-accent">{{ __('Log in') }}</a>
                    {{ __('to send the admins a message.') }}
                </p>
            @endauth
        </div>
    @endif

    @if (! $email && ! $form)
        <p class="text-[15px] text-ink-soft">{{ __('site.the_admins_have_not_set_a_contact_email_address') }}.</p>
    @endif

    <p class="text-[15px] text-mute">{{ __('To report a post, use Report in its menu instead.') }} <a href="/site/kb/report-something" class="font-semibold text-accent">{{ __('How reporting works') }}</a></p>
</div>
@endsection
