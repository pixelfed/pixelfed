@props(['url'])
<x-mail::rows>
<x-mail::row icon="link" :label="__('emails.common.fallback')"><a class="link" href="{{ $url }}" target="_blank">{{ $url }}</a></x-mail::row>
</x-mail::rows>
