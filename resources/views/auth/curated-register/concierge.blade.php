@extends('layouts.auth')

@section('title', __('Reply to the admins'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 4])

    @if ($emailConfirmed)
        <x-auth.heading :title="__('Reply to the admins')">
            {{ __('Your email is confirmed. Continue to read the request and send your reply.') }}
        </x-auth.heading>
        <x-auth.button href="/auth/sign_up/concierge/form">{{ __('Continue') }}</x-auth.button>
    @else
        @include('auth.curated-register.partials.message-email-confirm')
    @endif
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
