@extends('layouts.docs')

@section('title', __('Muting and blocking'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Stop seeing someone, or stop them from reaching you.')
@section('description', 'What muting and blocking do and where to manage them.')

@section('content')
<div class="prose-doc">
    <dl>
        <dt>Mute</dt>
        <dd>You won't see their posts in your feeds. They can still follow you and see your posts, and they aren't told.</dd>
        <dt>Block</dt>
        <dd>They can't follow you, see your posts or message you, and they stop following you. They aren't told, but they may notice.</dd>
        <dt>Block a server</dt>
        <dd>You won't see posts, comments or notifications from anyone on that server.</dd>
    </dl>

    <h2>Manage who you mute and block</h2>
    <ul>
        <li>Mute, block or remove followers from <a href="/settings/relationships">Relationships</a>. Open the options next to an account.</li>
        <li>See and undo mutes in <a href="/settings/privacy/muted">Muted accounts</a>.</li>
        <li>See and undo blocks in <a href="/settings/privacy/blocked">Blocked accounts</a>.</li>
        <li>Block whole servers in <a href="/settings/privacy/domains">Blocked servers</a>.</li>
    </ul>
    <p>If someone is breaking the rules, also <a href="/site/kb/report-something">report them</a> so the admins can act.</p>
</div>
@endsection
