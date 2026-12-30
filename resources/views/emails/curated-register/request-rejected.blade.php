@php($domain = config('pixelfed.domain.app'))
<x-mail::email>
<x-mail::card :title="__('emails.application.rejected_title')">
<x-mail::text>{{ __('emails.application.rejected_text', ['domain' => $domain]) }}</x-mail::text>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="people" :label="__('emails.application.rejected_rules')" :hint="__('emails.application.rejected_rules_hint')" :url="route('help.community-guidelines')" />
<x-mail::row icon="chat" :label="__('emails.application.rejected_contact')" :hint="__('emails.application.rejected_contact_hint')" :url="route('site.contact')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
