@extends('layouts.docs')

@section('title', __('helpcenter.stories'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Stories are photos and videos that disappear after 24 hours.')
@section('description', 'How stories work and who can see them.')

@section('content')
<div class="prose-doc">
    @unless ((bool) config_cache('instance.stories.enabled'))
        <p><strong>Stories are turned off on this server.</strong></p>
    @endunless
    <ul>
        <li>Stories from people you follow appear at the top of your home feed. Select one to watch it.</li>
        <li>To add a story, select <strong>Your story</strong> at the top of your home feed and choose a photo. You can add text, hashtags and mentions of people who follow you.</li>
        <li>Open your own story to see who viewed it, add another or delete one.</li>
        <li>A story disappears 24 hours after it's posted.</li>
        <li>Only your followers can see your stories.</li>
        <li>People can reply to a story if you allow it. Replies arrive as direct messages.</li>
    </ul>
</div>
@endsection
