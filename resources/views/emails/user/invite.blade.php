@php($domain = config('pixelfed.domain.app'))
@php($name = config_cache('app.name'))
<x-mail::email :preheader="__('emails.invite.preheader', ['domain' => $domain])">
<x-mail::card :title="__('emails.invite.title', ['name' => $name])">
<x-mail::text>{{ __('emails.invite.text', ['domain' => $domain]) }}</x-mail::text>
@if (filled($invite->message))
<x-mail::quote :text="$invite->message" />
@endif
<x-mail::button :url="$invite->url()">{{ __('emails.invite.button') }}</x-mail::button>
</x-mail::card>
<x-mail::fallback :url="$invite->url()" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
