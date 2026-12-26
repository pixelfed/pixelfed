<x-mail::email>
{{ $slot }}

@isset($subcopy)
{{ $subcopy }}
@endisset
</x-mail::email>
