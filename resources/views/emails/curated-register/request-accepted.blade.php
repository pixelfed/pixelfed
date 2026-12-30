@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.application.accepted_text')">
<x-mail::card :title="__('emails.application.accepted_title')">
<x-mail::text>{{ __('emails.application.accepted_text') }}</x-mail::text>
<x-mail::button :url="url('/login?email='.urlencode($verify->email))">{{ __('emails.application.accepted_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->username" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="help" :label="__('emails.application.accepted_help')" :hint="__('emails.application.accepted_help_hint')" :url="route('site.help')" />
<x-mail::row icon="people" :label="__('emails.application.accepted_rules')" :hint="__('emails.application.accepted_rules_hint', ['domain' => $domain])" :url="route('help.community-guidelines')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
