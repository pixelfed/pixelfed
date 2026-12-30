@extends('layouts.auth')

@section('title', __('Resend confirmation'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 3])

    <x-auth.heading :title="__('Resend confirmation')">
        {{ __('Enter the email address you applied with and we will send a new confirmation link.') }}
    </x-auth.heading>

    <x-auth.errors :except="['email']" />

    <form method="POST" action="/auth/sign_up/resend-confirmation" class="flex flex-col gap-5">
        @csrf

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            autocomplete="email"
            required
            autofocus
        />

        <x-captcha surface="curated_register" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send confirmation link') }}</x-auth.button>
    </form>
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
