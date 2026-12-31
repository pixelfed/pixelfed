@extends('layouts.docs')

@php
$types = collect(explode(',', (string) config_cache('pixelfed.media_types')))
->map(fn ($type) => strtoupper(trim(\Illuminate\Support\Str::after($type, '/'))))
->filter()
->unique()
->values();
$maxSize = (int) config_cache('pixelfed.max_photo_size');
@endphp

@section('title', __('helpcenter.sharingMedia'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Post photos and videos, add captions and descriptions, and choose who sees them.')
@section('description', 'How to share photos and videos, write captions and alt text, and control who can comment.')

@section('content')
<div class="prose-doc">
    <details>
        <summary>How do I create a post?</summary>
        <ol>
            <li>Select the camera button in the navigation, or go to <a href="/compose">{{ config('pixelfed.domain.app') }}/compose</a>.</li>
            <li>Choose the photos or videos you want to share.</li>
            <li>Add a caption, descriptions, a place and anything else you like.</li>
            <li>Select <strong>Share</strong>.</li>
        </ol>
    </details>
    <details>
        <summary>How many photos or videos can I add to one post?</summary>
        <p>Up to <strong>{{ (int) config_cache('pixelfed.max_album_length') }}</strong>.@if (str_contains((string) config_cache('pixelfed.media_types'), 'video/')) You can mix photos with {{ \App\Services\Media\AlbumVideos::limit() === 1 ? 'one video' : 'up to '.\App\Services\Media\AlbumVideos::limit().' videos' }}.@endif Select several files at once, or add them one at a time.</p>
    </details>
    <details>
        <summary>How do I edit a photo before sharing it?</summary>
        <p>Select <strong>Edit</strong> on a photo in the composer. The editor has three tools:</p>
        <ul>
            <li><strong>Crop</strong>: pick a shape like Square or 4:5, drag the corners, straighten, rotate and flip.</li>
            <li><strong>Filters</strong>: pick one of {{ count(\App\Util\Media\Filter::names()) }} filters and set its strength.</li>
            <li><strong>Adjust</strong>: brightness, contrast, saturation, warmth, tint, highlights, shadows, fade, vignette, sharpen and grain.</li>
        </ul>
        <p>Hold the eye button to compare with the original. Your edits are saved into a new copy of the photo before it uploads, so everyone sees the same result. Camera details like the camera and lens are kept, but location is not.</p>
        <p>Photos upload when you select <strong>Share</strong>, so you can keep editing until then. Photos you don't edit upload exactly as they are.</p>
    </details>
    <details>
        <summary>How long can a caption be?</summary>
        <p>Captions are optional and can be up to <strong>{{ (int) config_cache('pixelfed.max_caption_length') }}</strong> characters. You can mention up to {{ \App\Models\Status::MAX_MENTIONS }} people and use up to {{ \App\Models\Status::MAX_HASHTAGS }} hashtags.</p>
    </details>
    <details>
        <summary>How do I describe a photo for people who can't see it?</summary>
        <p>Each photo and video has a description field, sometimes called alt text. Screen readers read it aloud, and other servers receive it with your post. Descriptions can be up to {{ (int) config_cache('pixelfed.max_altext_length') }} characters.</p>
        <p>To always require a description before you share, turn on <strong>Require image descriptions</strong> in <a href="/settings/media">Media settings</a>.</p>
    </details>
    <details>
        <summary>What can I upload?</summary>
        <p>This server accepts {{ $types->join(', ', ' and ') }} files
            @if ($maxSize > 0) up to {{ $maxSize >= 1024 ? round($maxSize / 1024).' MB' : $maxSize.' KB' }} each
            @endif
            .
        </p>
    </details>
    <details>
        <summary>Who can see my post?</summary>
        <p>Pick an audience before you share:</p>
        <ul>
            <li><strong>Public</strong>: anyone, including people on other servers. Public posts can show up in hashtag and discover pages.</li>
            <li><strong>Unlisted</strong>: anyone with the link and your followers, but not in public feeds.</li>
            <li><strong>Followers only</strong>: only people who follow you.</li>
        </ul>
        <p>Read more about <a href="/site/kb/controlling-visibility">controlling visibility</a>.</p>
    </details>
    <details>
        <summary>How do I mark a post as sensitive?</summary>
        <p>Turn on <strong>Sensitive content</strong> before you share. People will see a warning and choose whether to show the post.</p>
    </details>
    <details>
        <summary>How do I turn off comments?</summary>
        <p>Turn off <strong>Allow comments</strong> before you share.</p>
    </details>
    <details>
        <summary>Can I edit a post after sharing it?</summary>
        <p>Yes. Open the <strong>More</strong> menu on your post and select <strong>Edit</strong>. You can change the caption, descriptions, place, sensitive setting and content warning. Edits are shown with an <strong>Edited</strong> label, and people can see earlier versions.</p>
    </details>
    <details>
        <summary>How do I add a post to a collection?</summary>
        <p>Choose a collection while composing, or open the <strong>More</strong> menu on any post and select <strong>Add to collection</strong>.</p>
    </details>
</div>
@endsection
