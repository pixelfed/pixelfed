@php($state = $approved ? 'approved' : 'declined')
<x-mail::email :preheader="__('emails.appeal.'.$state.'_text', ['domain' => $domain])">
<x-mail::card :title="__('emails.appeal.'.$state.'_title')">
<x-mail::text>{{ __('emails.appeal.'.$state.'_text', ['domain' => $domain]) }}</x-mail::text>
<x-mail::button :url="$approved ? $home : $url">{{ __('emails.appeal.'.$state.'_button', ['domain' => $domain]) }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$username" />
@if (! $approved && $next)
<x-mail::row icon="calendar" :label="__('emails.appeal.next')" :value="$next->isoFormat('LL')" />
@endif
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
