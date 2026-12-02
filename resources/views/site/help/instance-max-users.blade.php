@extends('layouts.docs')

@section('title', __('Account limit'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('description', 'Why this server may not be accepting new accounts.')

@section('content')
<div class="prose-doc">
    @if (config('pixelfed.max_users'))
        <p>This server limits how many accounts it hosts to keep the community healthy. If you were sent here, we have reached that limit or are not accepting new accounts right now.</p>
        <p>Try again later, or <a href="https://pixelfed.org/servers" rel="noopener">join a different Pixelfed server</a>. You can still follow people here from any server in the <a href="/site/kb/what-is-the-fediverse">fediverse</a>.</p>
    @else
        <p>This server doesn't limit how many accounts it hosts.</p>
        <p>If it isn't right for you, <a href="https://pixelfed.org/servers" rel="noopener">join a different Pixelfed server</a>.</p>
    @endif
</div>
@endsection
