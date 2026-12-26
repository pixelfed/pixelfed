@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="Str::limit($msg, 120)">
<x-mail::card :title="__('emails.message.title', ['domain' => $domain])">
<x-mail::quote :text="$msg" />
</x-mail::card>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
