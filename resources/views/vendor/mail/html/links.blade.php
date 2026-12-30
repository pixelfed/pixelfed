@props(['links'])
<p>@foreach ($links as $label => $url)<a href="{{ $url }}" target="_blank">{{ $label }}</a>@if (! $loop->last) &nbsp;&nbsp;&nbsp; @endif@endforeach</p>
