@extends('layouts.auth')

@section('title', __('Information requested'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 4])

    <x-auth.heading :title="__('The admins need more information')">
        {{ __('Before your application can be reviewed, the admins asked you to answer the request below.') }}
    </x-auth.heading>

    <x-auth.errors :except="['response']" />

    <figure class="mb-6 rounded-2xl bg-tile px-4 py-4">
        <figcaption class="mb-1.5 text-caption font-semibold text-mute">{{ __('From the admins') }}</figcaption>
        <blockquote class="text-[15px] leading-[1.5] break-words whitespace-pre-wrap">{{ $activity->message }}</blockquote>
    </figure>

    <form method="POST" action="/auth/sign_up/concierge/form" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="crid" value="{{ $activity->register_id }}">
        <input type="hidden" name="acid" value="{{ $activity->id }}">

        <x-auth.textarea
            name="response"
            :label="__('Your reply')"
            :hint="__('If the request is unclear, you can ask the admins for more context.')"
            :max="1000"
            rows="5"
            minlength="5"
            required
            autofocus
        />

        <x-captcha :show="$showCaptcha" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send reply') }}</x-auth.button>
    </form>
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
