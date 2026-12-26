<x-mail::email>
<x-mail::card>
<div class="markdown">
{{ Illuminate\Mail\Markdown::parse($slot) }}
@isset($subcopy)
<x-mail::subcopy>{{ $subcopy }}</x-mail::subcopy>
@endisset
</div>
</x-mail::card>
</x-mail::email>
