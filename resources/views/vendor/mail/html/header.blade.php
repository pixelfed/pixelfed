@props(['url'])
@php
    $domain = (string) config('pixelfed.domain.app');
    $assets = rtrim((string) config('app.url'), '/').'/img/email/';
@endphp
<tr>
<td class="header">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="mark" width="35">
<a href="{{ $url }}" target="_blank"><img class="mark-light" src="{{ $assets }}mark.png" width="26" height="26" alt=""><!--[if !mso]><!--><img class="mark-dark" src="{{ $assets }}mark-dark.png" width="26" height="26" alt=""><!--<![endif]--></a>
</td>
<td class="name"><a class="name" href="{{ $url }}" target="_blank">{{ $slot }}</a></td>
@if (strcasecmp(trim((string) $slot), $domain) !== 0)
<td class="domain" align="right">{{ $domain }}</td>
@endif
</tr>
</table>
</td>
</tr>
