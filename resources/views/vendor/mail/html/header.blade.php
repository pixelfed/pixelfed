@props(['url'])
@php
    $domain = (string) config('pixelfed.domain.app');
    $brand = \App\Services\BrandingService::email();
@endphp
<tr>
<td class="header">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
@if ($brand['mark'])
<td class="mark" width="{{ $brand['width'] + 9 }}" style="width: {{ $brand['width'] + 9 }}px">
<a href="{{ $url }}" target="_blank"><img class="mark-light" src="{{ $brand['mark'] }}" width="{{ $brand['width'] }}" height="26" alt="{{ $brand['name'] ? '' : $slot }}" @if ($brand['round']) style="border-radius: 6px" @endif><!--[if !mso]><!--><img class="mark-dark" src="{{ $brand['mark_dark'] }}" width="{{ $brand['width'] }}" height="26" alt="{{ $brand['name'] ? '' : $slot }}" @if ($brand['round']) style="border-radius: 6px" @endif><!--<![endif]--></a>
</td>
@endif
<td class="name">@if ($brand['name'])<a class="name" href="{{ $url }}" target="_blank">{{ $slot }}</a>@endif</td>
@if (strcasecmp(trim((string) $slot), $domain) !== 0)
<td class="domain" align="right">{{ $domain }}</td>
@endif
</tr>
</table>
</td>
</tr>
