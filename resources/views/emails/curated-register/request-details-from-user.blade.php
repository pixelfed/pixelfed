@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.application.details_text')">
<x-mail::card :title="__('emails.application.details_title')">
<x-mail::text>{{ __('emails.application.details_text') }}</x-mail::text>
<x-mail::quote :text="$activity->message" />
<x-mail::button :url="$activity->emailReplyUrl()">{{ __('emails.application.details_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->username" />
<x-mail::row icon="time" :label="__('emails.application.details_deadline')" :hint="__('emails.application.details_deadline_hint')" />
</x-mail::rows>
<x-mail::fallback :url="$activity->emailReplyUrl()" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
