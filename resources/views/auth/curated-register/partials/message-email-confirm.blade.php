<x-auth.heading :title="__('Reply to the admins')">
    {{ __('Enter the email address you applied with to see what the admins asked for.') }}
</x-auth.heading>

<x-auth.errors :except="['email']" />

<form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-col gap-5">
    @csrf
    <input type="hidden" name="action" value="email">

    <x-auth.input
        name="email"
        type="email"
        :label="__('auth.emailAddress')"
        autocomplete="email"
        required
        autofocus
    />

    <x-captcha surface="curated_register" wrapperClass="flex justify-center" />

    <x-auth.button>{{ __('Continue') }}</x-auth.button>
</form>
