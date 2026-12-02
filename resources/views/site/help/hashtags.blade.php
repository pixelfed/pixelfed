@extends('layouts.docs')

@section('title', __('helpcenter.hashtags'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'A hashtag is a word or phrase starting with #. It groups posts about the same topic.')
@section('description', 'How hashtags work, how to follow them and tips for using them.')

@section('content')
<div class="prose-doc">
    <ul>
        <li>Add a # before a word or phrase in your caption or comment to tag it, like #filmphotography.</li>
        <li>Each hashtag links to a page with other public posts using it.</li>
        <li>You can use up to {{ \App\Models\Status::MAX_HASHTAGS }} hashtags in a post or comment.</li>
    </ul>

    <details>
        <summary>Who can find my posts through a hashtag?</summary>
        <p>Only public posts show up on hashtag pages. Unlisted and followers-only posts keep their hashtags, but stay off those pages.</p>
    </details>
    <details>
        <summary>How do I follow a hashtag?</summary>
        <ol>
            <li>Select any hashtag, or search for one.</li>
            <li>Select <strong>Follow</strong>. New public posts with that hashtag appear in your home feed.</li>
        </ol>
        <p>To stop following, open the hashtag page and select <strong>Following</strong>. You can see every hashtag you follow in <a href="/settings/relationships">Relationships</a>.</p>
    </details>

    <h2>Tips</h2>
    <ul>
        <li>Hashtags can't contain spaces or punctuation. Use #streetphotography, not #street photography.</li>
        <li>Pick a few specific hashtags instead of many general ones.</li>
        <li>Search for a hashtag to see what people are already posting.</li>
    </ul>
</div>
@endsection
