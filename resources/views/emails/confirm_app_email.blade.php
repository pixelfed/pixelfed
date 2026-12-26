@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.confirm_app.preheader')">
<x-mail::card :title="__('emails.confirm_app.title')">
<x-mail::text>{{ __('emails.confirm_app.text') }}</x-mail::text>
<x-mail::button :url="$appUrl">{{ __('emails.confirm_app.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->user->username" />
<x-mail::row icon="phone" :label="__('emails.confirm_app.phone')" :hint="__('emails.confirm_app.phone_hint')" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.confirm_app.not_you')" :hint="__('emails.confirm_app.not_you_hint')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
