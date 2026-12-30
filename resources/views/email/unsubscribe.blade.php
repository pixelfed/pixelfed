@extends('layouts.auth')

@section('title', __('emails.unsubscribe.title'))

@section('content')
    @if ($done)
        <x-auth.heading :title="__('emails.unsubscribe.done_heading')">
            {{ __('emails.unsubscribe.'.$list.'_done', ['username' => $username]) }}
        </x-auth.heading>

        <p class="text-small text-mute">{{ __('emails.unsubscribe.security') }}</p>
    @else
        <x-auth.heading :title="__('emails.unsubscribe.'.$list.'_heading')">
            {{ __('emails.unsubscribe.'.$list.'_text', ['username' => $username]) }}
        </x-auth.heading>

        <form method="POST" action="{{ $url }}">
            <x-auth.button>{{ __('emails.unsubscribe.button') }}</x-auth.button>
        </form>
    @endif
@endsection
