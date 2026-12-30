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
        <p>Only public posts and public profiles can be embedded. Anyone can turn off embeds for their own posts and profile in <a href="/settings/privacy">Privacy settings</a>.</p>
        <h2>Get the code</h2>
        <p>Open the menu on a post and choose <strong>Embed</strong>, or open the menu on a profile and choose <strong>Embed profile</strong>. Pick what to show, then copy the code into your site.</p>
        @if ($postEmbeds)
            <h2>Embed a post</h2>
            <pre><code>&lt;blockquote class="pixelfed-embed" data-pixelfed="{{ $domain }}/p/username/123"&gt;
  &lt;a href="{{ $domain }}/p/username/123"&gt;Photo by @username on Pixelfed&lt;/a&gt;
&lt;/blockquote&gt;
&lt;script async src="{{ $domain }}/embed.js"&gt;&lt;/script&gt;</code></pre>
            <p>Add <code>data-caption="false"</code> or <code>data-likes="false"</code> to hide the caption or the like and comment counts, and <code>data-theme="light"</code> or <code>data-theme="dark"</code> to pick a theme. By default the embed matches your page.</p>
        @endif
        @if ($profileEmbeds)
            <h2>Embed a profile</h2>
            <pre><code>&lt;blockquote class="pixelfed-embed" data-pixelfed="{{ $domain }}/username" data-posts="9"&gt;
  &lt;a href="{{ $domain }}/username"&gt;@username on Pixelfed&lt;/a&gt;
&lt;/blockquote&gt;
&lt;script async src="{{ $domain }}/embed.js"&gt;&lt;/script&gt;</code></pre>
            <p>Use <code>data-posts</code> to show the latest 6, 9 or 12 posts.</p>
        @endif
        <h2>Sites that remove scripts</h2>
        <p>Some site builders and forums remove scripts. Choose <strong>Iframe only</strong> in the Embed window to get code that works there. Sites that support oEmbed, like WordPress, also turn a pasted post or profile link into an embed on their own.</p>
    @endif
</div>
@endsection
