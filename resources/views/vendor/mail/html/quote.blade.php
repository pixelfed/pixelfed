@props(['text' => ''])
<table class="quote" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="quote-cell" dir="auto">{!! nl2br(e(trim((string) $text))) !!}</td>
</tr>
</table>
