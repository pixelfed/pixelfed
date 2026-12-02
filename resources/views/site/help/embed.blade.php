@extends('layouts.docs')

@php
    $postEmbeds = (bool) config_cache('instance.embed.post');
    $profileEmbeds = (bool) config_cache('instance.embed.profile');
    $domain = config('app.url');
@endphp

@section('title', __('helpcenter.embed'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Show public posts and profiles on your own website.')
@section('description', 'How to embed posts and profiles from '.config('pixelfed.domain.app').' on another website.')

@section('content')
<div class="prose-doc">
    @if (! $postEmbeds && ! $profileEmbeds)
        <p><strong>Embeds are turned off on this server.</strong></p>
    @else
        <p>Only public posts and public profiles can be embedded. Anyone can turn off embeds for their own posts in <a href="/settings/privacy">Privacy settings</a>.</p>
        @if ($postEmbeds)
            <h2>Embed a post</h2>
            <p>Copy the post link, add <code>/embed</code> to the end and use it in an iframe:</p>
            <pre><code>&lt;iframe src="{{ $domain }}/p/username/123/embed" width="400" height="600" style="border:0" allowfullscreen&gt;&lt;/iframe&gt;</code></pre>
        @endif
        @if ($profileEmbeds)
            <h2>Embed a profile</h2>
            <p>Use the profile address with <code>/embed</code> at the end:</p>
            <pre><code>&lt;iframe src="{{ $domain }}/username/embed" width="400" height="600" style="border:0"&gt;&lt;/iframe&gt;</code></pre>
        @endif
    @endif
</div>
@endsection
