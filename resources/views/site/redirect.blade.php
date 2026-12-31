@extends('layouts.auth')

@php
    $siteName = config_cache('app.name') ?: 'Pixelfed';
@endphp

@section('title', __('Leaving :app', ['app' => $siteName]))

@section('content')
    <x-auth.heading :title="__('You are leaving :app', ['app' => $siteName])">
        {{ __('This link goes to :host. Continue only if you trust it.', ['host' => $host]) }}
    </x-auth.heading>

    <p class="mb-7 rounded-2xl bg-tile px-4 py-3 text-small break-all text-ink-soft">{{ $url }}</p>

    <div class="flex flex-col gap-3">
        <x-auth.button :href="$url" rel="noreferrer noopener nofollow">{{ __('Continue to :host', ['host' => $host]) }}</x-auth.button>
        <x-auth.button href="/" variant="quiet">{{ __('Back to :app', ['app' => $siteName]) }}</x-auth.button>
    </div>
@endsection
