@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.email_changed.preheader')">
<x-mail::card :title="__('emails.email_changed.title')">
<x-mail::text>{{ __('emails.email_changed.text') }}</x-mail::text>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.email_changed.not_you')" :hint="__('emails.email_changed.not_you_hint', ['domain' => $domain])" :url="route('site.contact')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.security') }}</p>
</x-slot:footer>
</x-mail::email>
