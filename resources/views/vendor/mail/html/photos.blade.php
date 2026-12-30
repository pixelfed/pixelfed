@props(['photos', 'title' => null])
@php
    $photos = array_values($photos);
    $pairs = array_chunk(array_slice($photos, 1), 2);
@endphp
@if (filled($title))
<table class="block-title" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-title-cell">{{ $title }}</td>
</tr>
</table>
@endif
@if ($photos)
<table class="block" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-cell">
<x-mail::photo :photo="$photos[0]" />
</td>
</tr>
</table>
@endif
@foreach ($pairs as $pair)
@if (count($pair) === 2)
<table class="block" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="block-cell pair-start" width="50%" valign="top">
<x-mail::photo :photo="$pair[0]" small />
</td>
<td class="block-cell pair-end" width="50%" valign="top">
<x-mail::photo :photo="$pair[1]" small />
</td>
</tr>
</table>
@endif
@endforeach
