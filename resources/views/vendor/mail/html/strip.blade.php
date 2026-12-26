@props(['photos'])
@php
    $width = (int) floor(540 / max(1, count($photos)));
@endphp
<tr>
<td class="strip">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
@foreach ($photos as $photo)
<td class="strip-cell" width="{{ round(100 / count($photos), 2) }}%"><a href="{{ $photo['link'] }}" target="_blank"><img class="photo-image" src="{{ $photo['url'] }}" width="{{ $width }}" alt="{{ $photo['alt'] }}"></a></td>
@endforeach
</tr>
</table>
</td>
</tr>
