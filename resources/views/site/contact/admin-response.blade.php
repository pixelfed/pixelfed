@extends('layouts.docs')

@section('title', __('Response to your message'))
@section('robots', 'noindex')
@section('bare', true)
@section('eyebrow', __('Message #:id', ['id' => $contact->id]))

@section('content')
<div class="flex flex-col gap-8">
    <section class="flex flex-col gap-3" aria-labelledby="contact-sent">
        <h2 id="contact-sent" class="font-display text-title-sm">{{ __('You wrote') }}</h2>
        <p class="rounded-2xl bg-tile px-5 py-4 text-[15px] leading-[1.55] whitespace-pre-line text-ink-soft">{{ $contact->message }}</p>
        <p class="text-small text-mute">
            <time datetime="{{ $contact->created_at->toIso8601String() }}">{{ __('Sent :date', ['date' => $contact->created_at->format('M j, Y g:i A')]) }}</time>
        </p>
    </section>

    @if ($contact->response)
        <section class="flex flex-col gap-3" aria-labelledby="contact-reply">
            <h2 id="contact-reply" class="font-display text-title-sm">{{ __('The admins replied') }}</h2>
            <p class="rounded-2xl border border-line px-5 py-4 text-[15px] leading-[1.55] whitespace-pre-line">{{ $contact->response }}</p>
            @if ($contact->responded_at)
                <p class="text-small text-mute">
                    <time datetime="{{ $contact->responded_at->toIso8601String() }}">{{ __('Replied :date', ['date' => $contact->responded_at->format('M j, Y g:i A')]) }}</time>
                </p>
            @endif
        </section>
    @endif

    <p class="text-[15px] text-mute">
        {{ __('Want to reply?') }}
        <a href="/site/contact" class="font-semibold text-accent">{{ __('Send a new message') }}</a>
    </p>
</div>
@endsection
