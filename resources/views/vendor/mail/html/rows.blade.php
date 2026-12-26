@props(['title' => null])
@if (filled($title))
<table class="block-title" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-title-cell">{{ $title }}</td>
</tr>
</table>
@endif
<table class="block" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-cell">
<table class="group" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{{ $slot }}
</table>
</td>
</tr>
</table>
