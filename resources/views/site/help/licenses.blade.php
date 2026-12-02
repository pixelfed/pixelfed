@extends('layouts.docs')

@section('title', __('Licenses'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Tell people how they may use the photos and videos you share.')
@section('description', 'How Creative Commons licenses work on '.config('pixelfed.domain.app').'.')

@section('content')
<div class="prose-doc">
    <p>A Creative Commons license is a public copyright license. It lets you give others permission to share, use or build on your work while you keep the copyright.</p>
    <p>Pick a default license for new posts in <a href="/settings/media">Media settings</a>. You can also apply it to the posts you already shared.</p>
    <p>Learn about each license at <a href="https://creativecommons.org/licenses/" rel="nofollow noopener">creativecommons.org</a>.</p>
</div>
@endsection
