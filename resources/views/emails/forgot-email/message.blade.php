@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.forgot_email.preheader')">
<x-mail::card :title="__('emails.forgot_email.title')">
<x-mail::text>{{ __('emails.forgot_email.text') }}</x-mail::text>
<x-mail::button :url="url('/login?email='.urlencode($user->email))">{{ __('emails.forgot_email.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$user->username" />
<x-mail::row icon="mail" :label="__('emails.common.email')" :value="$user->email" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="key" :label="__('emails.forgot_email.reset')" :hint="__('emails.forgot_email.reset_hint')" :url="route('password.request')" />
<x-mail::row icon="shield" :label="__('emails.forgot_email.not_you')" :hint="__('emails.forgot_email.not_you_hint')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
