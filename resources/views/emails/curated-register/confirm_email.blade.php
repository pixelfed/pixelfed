@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.application.confirm_text', ['domain' => $domain])">
<x-mail::card :title="__('emails.application.confirm_title')">
<x-mail::text>{{ __('emails.application.confirm_text', ['domain' => $domain]) }}</x-mail::text>
<x-mail::button :url="$verify->emailConfirmUrl()">{{ __('emails.application.confirm_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->username" />
<x-mail::row icon="time" :label="__('emails.common.expires')" :value="trans_choice('emails.common.days', 7)" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.confirm.not_you')" :hint="__('emails.confirm.not_you_hint')" />
</x-mail::rows>
<x-mail::fallback :url="$verify->emailConfirmUrl()" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
