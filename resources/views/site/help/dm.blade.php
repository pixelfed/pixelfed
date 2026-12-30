@extends('layouts.docs')

@section('title', __('helpcenter.directMessages'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Send private messages and photos to other people.')
@section('description', 'How direct messages work and who can message you.')

@section('content')
<div class="prose-doc">
    <details>
        <summary>How do I send a message?</summary>
        <ol>
            <li>Select <strong>Messages</strong> in the navigation.</li>
            <li>Select <strong>New message</strong> and search for the person you want to write to.</li>
            <li>Type your message, or add a photo, and send it.</li>
        </ol>
        <p>Your conversations stay in <a href="/messages">Messages</a>.</p>
    </details>
    <details>
        <summary>Can I message people I don't follow?</summary>
        <p>Yes, but they decide whether to accept messages from people they don't follow. If you only want messages from people you follow, turn off <strong>Messages from anyone</strong> in <a href="/settings/privacy">Privacy settings</a>.</p>
    </details>
    <details>
        <summary>Are messages private?</summary>
        <p>Only you and the people in the conversation can see your messages. Messages are not end-to-end encrypted, so don't share anything you would not want the server admins to be able to read.</p>
    </details>
    <details>
        <summary>Someone is sending me unwanted messages.</summary>
        <p>Block them to stop them from contacting you, and report them to the admins. See <a href="/site/kb/blocking-accounts">muting and blocking</a> and <a href="/site/kb/report-something">reporting</a>.</p>
    </details>
</div>
@endsection
