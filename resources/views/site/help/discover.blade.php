@extends('layouts.docs')

@section('title', __('helpcenter.discover'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Find new posts, people and topics on this server and across the fediverse.')
@section('description', 'How to find trending posts, popular accounts and hashtags.')

@section('content')
<div class="prose-doc">
    <h2>Use Search</h2>
    <p>Select <strong>Search</strong> in the navigation. Before you type anything, you'll see:</p>
    <ul>
        <li><strong>Popular accounts</strong> worth following.</li>
        <li><strong>Trending</strong> posts from today, this month or this year.</li>
    </ul>
    <p>Type a name, username, hashtag or link to search. To find someone on another server, search their full address, like <code>@name@example.social</code>.</p>

    <h2>Tips</h2>
    <ul>
        <li>Add a few relevant <a href="/site/kb/hashtags">hashtags</a> to make your posts easier to find.</li>
        <li>Only public posts appear in trending and hashtag pages.</li>
        <li>Follow hashtags to see new posts about topics you like in your home feed.</li>
    </ul>
</div>
@endsection
