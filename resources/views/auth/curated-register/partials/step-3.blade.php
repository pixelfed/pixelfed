@if (isset($verifiedEmail))
    @include('auth.curated-register.partials.done', [
        'icon' => 'mail-outline',
        'title' => __('Check your inbox'),
        'lead' => __('We sent you a link. Open it to confirm your email and send your application to the admins.'),
        'body' => __('The link expires after 24 hours.'),
    ])
@else
    <x-auth.heading :title="__('Confirm your email')">
        {{ __('Make sure this is right. We will send a confirmation link you need to open before your application is reviewed.') }}
    </x-auth.heading>

    <x-auth.errors :except="['email']" />

    <form method="POST" action="/auth/sign_up" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="step" value="3">

        <x-auth.input
            name="email"
            type="email"
            :label="__('auth.emailAddress')"
            :value="old('email', session('cur-reg.form-email'))"
            autocomplete="email"
            required
            autofocus
        />

        <x-captcha surface="curated_register" wrapperClass="flex justify-center" />

        <x-auth.button>{{ __('Send confirmation link') }}</x-auth.button>
    </form>
@endif
