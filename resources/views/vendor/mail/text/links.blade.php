@props(['links'])
@foreach ($links as $label => $url)
{{ $label }}: {{ $url }}
@endforeach
