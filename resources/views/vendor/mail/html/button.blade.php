@props(['url', 'color' => 'primary', 'align' => 'center'])
<table class="action" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="button" align="center"><a class="button-link" href="{{ $url }}" target="_blank" rel="noopener">{{ $slot }}</a></td>
</tr>
</table>
