@extends('layouts.auth')

@php
    $domain = config('pixelfed.domain.app');
    $heading = $held === 'review'
        ? __(':app is waiting for approval', ['app' => $name])
        : __(":app can't sign in here", ['app' => $name]);
    $body = $held === 'review'
        ? __('The admins of :domain check new apps before they can sign anyone in. Try again later.', ['domain' => $domain])
        : __('The admins of :domain have turned this app off.', ['domain' => $domain]);
@endphp

@section('title', $held === 'review' ? __('Waiting for approval') : __('App turned off'))

@section('content')
    <div class="flex flex-col items-center text-center">
        <div class="mb-6 flex size-16 items-center justify-center rounded-2xl bg-screen font-display text-[28px] font-bold" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</div>
        <x-auth.heading :title="$heading" class="items-center">{{ $body }}</x-auth.heading>
        <x-auth.button href="/">{{ __('Go to :name', ['name' => config_cache('app.name') ?: 'Pixelfed']) }}</x-auth.button>
    </div>
@endsection
