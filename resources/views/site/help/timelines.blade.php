@extends('layouts.docs')

@section('title', __('helpcenter.timelines'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Timelines show posts in the order they were shared. No algorithm decides what you see.')
@section('description', 'The difference between the Home, Local and Network feeds.')

@section('content')
<div class="prose-doc">
    <p>Use the feed switcher at the top of your home page to change feeds.</p>
    <dl>
        <dt>Home</dt>
        <dd>Posts from people and hashtags you follow.</dd>
        <dt>Local</dt>
        <dd>Public posts from everyone on {{ config('pixelfed.domain.app') }}.</dd>
        @if ((bool) config_cache('federation.network_timeline'))
            <dt>Network</dt>
            <dd>Public posts from other servers that people here follow. These posts are not moderated by this server first.</dd>
        @endif
    </dl>

    <h2>Tips</h2>
    <ul>
        <li>Mute or block accounts to keep them out of your feeds. See <a href="/site/kb/blocking-accounts">muting and blocking</a>.</li>
        <li>Share a post as <strong>Unlisted</strong> to keep it out of the Local and Network feeds.</li>
        <li>Hide posts with words you don't want to see using <a href="/settings/filters">Filters</a>.</li>
    </ul>
</div>
@endsection
