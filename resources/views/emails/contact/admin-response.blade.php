@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.support.reply_text', ['domain' => $domain])">
<x-mail::card :title="__('emails.support.reply_title')">
<x-mail::text>{{ __('emails.support.reply_text', ['domain' => $domain]) }}</x-mail::text>
<x-mail::quote :text="Str::limit($contact->message, 200)" />
<x-mail::button :url="$url">{{ __('emails.support.reply_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="document" :label="__('emails.support.ticket')" :value="$contact->id" />
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$contact->user->username" />
</x-mail::rows>
<x-mail::fallback :url="$url" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
