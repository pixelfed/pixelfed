@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.code.preheader')">
<x-mail::card :title="__('emails.code.title')">
<x-mail::text>{{ __('emails.code.text', ['domain' => $domain]) }}</x-mail::text>
<x-mail::code>{{ $code }}</x-mail::code>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="time" :label="__('emails.code.expires')" :value="trans_choice('emails.common.hours', $hours)" />
<x-mail::row icon="shield" :label="__('emails.code.not_you')" :hint="__('emails.code.not_you_hint')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
