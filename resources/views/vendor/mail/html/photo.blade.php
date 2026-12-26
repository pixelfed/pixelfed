@props(['photo', 'small' => false])
@php
    $assets = rtrim((string) config('app.url'), '/').'/img/email/';
@endphp
<table class="card" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="photo"><a href="{{ $photo['link'] }}" target="_blank"><img class="photo-image" src="{{ $photo['url'] }}" width="{{ $small ? 263 : 540 }}" alt="{{ $photo['alt'] }}"></a></td>
</tr>
<tr>
<td class="{{ $small ? 'photo-cell-small' : 'photo-cell' }}">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="photo-name"><a class="photo-name" href="{{ $photo['link'] }}" target="_blank">{{ $photo['username'] }}</a></td>
<td class="photo-likes" align="right"><img class="photo-heart" src="{{ $assets }}heart.png" width="16" height="16" alt="{{ __('emails.common.likes') }}"> {{ number_format($photo['likes']) }}</td>
</tr>
</table>
@if (! $small && filled($photo['caption']))
<p class="photo-caption" dir="auto">{{ $photo['caption'] }}</p>
@endif
</td>
</tr>
</table>
