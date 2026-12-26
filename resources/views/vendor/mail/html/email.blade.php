@props(['preheader' => null])
<x-mail::layout :preheader="$preheader">
<x-slot:header>
<x-mail::header :url="config('app.url')">{{ config_cache('app.name') }}</x-mail::header>
</x-slot:header>
{{ $slot }}
<x-slot:footer>
<x-mail::footer>
@isset($footer)
{{ $footer }}
@endisset
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
