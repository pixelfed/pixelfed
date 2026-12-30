@php
    $rules = json_decode((string) config_cache('app.rules'), true);
    $rules = is_array($rules) ? array_values(array_filter($rules, fn ($rule) => is_string($rule) && trim($rule) !== '')) : [];
    $minAge = (int) config('pixelfed.min_registration_age', 16);
@endphp

<x-auth.heading :title="__('Before you continue')">
    @if (count($rules))
        {{ __('Please read the rules set by the admins of :domain.', ['domain' => config('pixelfed.domain.app')]) }}
    @else
        {{ __("The admins haven't set community rules, but please review our") }}
        <a href="{{ route('site.terms') }}" class="font-semibold text-ink underline underline-offset-2">{{ __('Terms of Use') }}</a>
        {{ __('and') }}
        <a href="{{ route('site.privacy') }}" class="font-semibold text-ink underline underline-offset-2">{{ __('Privacy Policy') }}</a>.
    @endif
</x-auth.heading>

<x-auth.errors :except="['dob']" />

@if (count($rules))
    @include('auth.curated-register.partials.server-rules', ['rules' => $rules])
@endif

<form method="POST" action="/auth/sign_up" class="mt-7 flex flex-col gap-5">
    @csrf
    <input type="hidden" name="step" value="1">

    <x-auth.input
        name="dob"
        type="date"
        :label="__('Date of birth')"
        :value="''"
        :hint="__('Only used to check that you are at least :age. We do not store it.', ['age' => $minAge])"
        min="{{ now()->subYears(120)->toDateString() }}"
        max="{{ now()->toDateString() }}"
        autocomplete="bday"
        class="appearance-none"
        required
    />

    <x-auth.button>{{ __('Accept rules and continue') }}</x-auth.button>
</form>
