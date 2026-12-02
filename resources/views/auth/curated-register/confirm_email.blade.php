@extends('layouts.auth')

@section('title', __('Confirm your email'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 3])

    <x-auth.heading :title="__('Confirm your email')">
        {{ __('Confirm your email address so the admins can review your application.') }}
    </x-auth.heading>

    <x-auth.errors />

    <form method="POST" action="/auth/sign_up/confirm" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="sid" value="{{ request()->input('sid') }}">
        <input type="hidden" name="code" value="{{ request()->input('code') }}">

        <x-captcha surface="curated_register" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Confirm email address') }}</x-auth.button>
    </form>
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
