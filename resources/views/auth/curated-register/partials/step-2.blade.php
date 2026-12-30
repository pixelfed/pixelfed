@php
    $domain = config('pixelfed.domain.app');
    $minPassword = 8;
@endphp

<x-auth.heading :title="__('Your details')">
    {{ __('Moderators review every application to :domain. Tell them a little about yourself.', ['domain' => $domain]) }}
</x-auth.heading>

<x-auth.errors :except="['username', 'email', 'password', 'password_confirmation', 'reason', 'agree']" />

<form method="POST" action="/auth/sign_up" class="flex flex-col gap-5">
    @csrf
    <input type="hidden" name="step" value="2">

    <x-auth.input
        name="username"
        :label="__('auth.username')"
        :value="old('username', session('cur-reg.form-username'))"
        :suffix="'@'.$domain"
        :hint="__('Letters and numbers, plus one dash, period or underscore.')"
        autocomplete="username"
        autocapitalize="off"
        spellcheck="false"
        minlength="2"
        maxlength="30"
        required
        autofocus
    />

    <x-auth.input
        name="email"
        type="email"
        :label="__('auth.emailAddress')"
        :value="old('email', session('cur-reg.form-email'))"
        autocomplete="email"
        required
    />

    <x-auth.password
        :label="__('auth.password')"
        :hint="__('At least :count characters.', ['count' => $minPassword])"
        autocomplete="new-password"
        minlength="{{ $minPassword }}"
        required
    />

    <x-auth.password
        name="password_confirmation"
        id="password-confirm"
        :label="__('auth.confirm-password')"
        autocomplete="new-password"
        required
    />

    <x-auth.textarea
        name="reason"
        :label="__('Why do you want to join?')"
        :value="old('reason', session('cur-reg.form-reason'))"
        :hint="__('At least 20 characters. Links to your other accounts help.')"
        :max="1000"
        rows="5"
        minlength="20"
        required
    />

    <div class="flex flex-col gap-1.5">
        <x-auth.checkbox name="agree" value="1" :checked="old('agree')" required>
            {{ __('I have read and agree to the') }}
            <a href="{{ route('site.terms') }}" target="_blank" class="font-semibold underline underline-offset-2">{{ __('Terms of Use') }}</a>
            {{ __('and') }}
            <a href="{{ route('site.privacy') }}" target="_blank" class="font-semibold underline underline-offset-2">{{ __('Privacy Policy') }}</a>.
        </x-auth.checkbox>
        @error('agree')
            <p class="text-caption text-like">{{ $message }}</p>
        @enderror
    </div>

    <x-auth.button>{{ __('Continue') }}</x-auth.button>
</form>
