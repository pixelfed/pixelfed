@props(['photos', 'title' => null])
@if (filled($title))
{{ $title }}
@endif

@foreach ($photos as $photo)
<x-mail::photo :photo="$photo" />
@endforeach
{{ PHP_EOL }}
