@props(['icon', 'label', 'value' => null, 'hint' => null, 'url' => null])
@php
    $assets = rtrim((string) config('app.url'), '/').'/img/email/';
    $aside = filled($value) || $url;
@endphp
<tr class="row">
<td class="row-icon" width="56" align="center" valign="middle"><img src="{{ $assets.$icon }}.png" width="22" height="22" alt=""></td>
<td class="row-label{{ $aside ? '' : ' row-wide' }}" valign="middle"@if (! $aside) colspan="2"@endif>@if ($url)<a class="row-link" href="{{ $url }}" target="_blank">{{ $label }}</a>@else{{ $label }}@endif
@if (filled($hint))
<br><span class="row-hint">{{ $hint }}</span>
@endif
@if ($slot->isNotEmpty())
<br><span class="row-hint row-break">{{ $slot }}</span>
@endif
</td>
@if ($aside)
<td class="row-value" align="right" valign="middle">@if (filled($value)){{ $value }}@else<a href="{{ $url }}" target="_blank"><img class="chevron" src="{{ $assets }}chevron.png" width="16" height="16" alt=""></a>@endif</td>
@endif
</tr>
