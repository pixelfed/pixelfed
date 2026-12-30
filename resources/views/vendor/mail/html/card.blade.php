@props(['title' => null])
<table class="block" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-cell">
<table class="card" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@isset($top)
{{ $top }}
@endisset
<tr>
<td class="card-cell">
@if (filled($title))
<h1 class="title">{{ $title }}</h1>
@endif
{{ $slot }}
</td>
</tr>
</table>
</td>
</tr>
</table>
