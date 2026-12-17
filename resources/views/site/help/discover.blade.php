@extends('layouts.docs')

@section('title', __('helpcenter.discover'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Find posts you might have missed, and search for people and topics on this server and across the fediverse.')
@section('description', 'How Discover picks posts, how to see fewer of something, and how to search.')

@section('content')
<div class="prose-doc">
    <h2>Use Discover</h2>
    <p>Select <strong>Discover</strong> in the navigation. It shows public posts from this server, from people you don't follow yet:</p>
    <ul>
        <li><strong>For you</strong> picks posts you might have missed.</li>
        <li><strong>Trending</strong> shows the most popular posts this week.</li>
        <li>Categories, when this server has them, show popular posts about one topic.</li>
    </ul>
    <p>Discover never shows sensitive posts or posts with content warnings. Use the switch at the top to see posts as a grid or in masonry.</p>

    <h2>How For you is picked</h2>
    <p>For you starts with what is popular here. Once you like, bookmark or add a few posts to collections, it learns from them:</p>
    <ul>
        <li>Posts with hashtags you often engage with move up.</li>
        <li>So do posts liked by people who like the same posts as you.</li>
        <li>About one in four posts is still simply popular, so you keep seeing something new.</li>
    </ul>
    <p>What Discover learns is only used for Discover and stays on this server. It isn't shared or sent anywhere.</p>

    <h2>See less of something</h2>
    <p>Open the menu on a post, or press and hold it on a phone:</p>
    <ul>
        <li><strong>Not interested</strong> hides the post, and posts with the same hashtags show up less.</li>
        <li><strong>Show fewer from</strong> hides that person's posts from Discover.</li>
    </ul>
    <p>Select <strong>Undo</strong> on the hidden post to change your mind.</p>

    <h2>Turn it off or start over</h2>
    <p>Go to <strong>Settings</strong>, <strong>Feeds and media</strong>, then <a href="/settings/discover">Discover</a>. Turn off <strong>Personalize Discover</strong> to only see what is popular, or select <strong>Reset</strong> to make Discover forget what it learned, including posts you hid.</p>

    <h2>Use Search</h2>
    <p>Select <strong>Search</strong> in the navigation, or the search button at the top of Discover on a phone. Before you type anything, you'll see:</p>
    <ul>
        <li><strong>Popular accounts</strong> worth following.</li>
        <li><strong>Trending</strong> posts from today, this month or this year.</li>
    </ul>
    <p>Type a name, username, hashtag or link to search. To find someone on another server, search their full address, like <code>@name@example.social</code>.</p>

    <h2>Tips</h2>
    <ul>
        <li>Add a few relevant <a href="/site/kb/hashtags">hashtags</a> to make your posts easier to find.</li>
        <li>Only public posts appear in Discover, trending and hashtag pages.</li>
        <li>Follow hashtags to see new posts about topics you like in your home feed.</li>
    </ul>
</div>
@endsection
