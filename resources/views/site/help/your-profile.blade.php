@extends('layouts.docs')

@php
    $deleteAfter = config('pixelfed.account_delete_after');
@endphp

@section('title', __('helpcenter.profile'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Edit your profile, keep your account private and secure, move to another server or leave.')
@section('description', 'How to edit your profile, make your account private, secure it, migrate it or delete it.')

@section('content')
<div class="prose-doc">
    <h2>Edit your profile</h2>
    <details>
        <summary>How do I change my name, bio, photo or password?</summary>
        <p>Open <a href="/settings">Settings</a> and select your profile at the top, or go straight to <a href="/settings/profile/edit">Edit profile</a>. Your photo, name, website, bio and pronouns are there. Select <strong>Save</strong> when you are done. To change your password, go to <a href="/settings/password">Password</a> under <strong>Account</strong>.</p>
    </details>
    <details>
        <summary>Why can't I change my username?</summary>
        <p>Other servers in the fediverse identify you by your username, so changing it would break your follows and posts there. To use a different username, create a new account and <a href="/site/kb/account-migration">move your followers</a>.</p>
    </details>

    <h2>Privacy</h2>
    <details>
        <summary>How do I make my account private?</summary>
        <ol>
            <li>Go to <a href="/settings/privacy">Privacy settings</a>.</li>
            <li>Turn on <strong>Private account</strong>.</li>
            <li>Choose what happens to your current followers.</li>
        </ol>
        <p>Once your account is private, people need your approval to follow you, and only followers see your posts.</p>
    </details>
    <details>
        <summary>Can I keep my profile out of search engines?</summary>
        <p>Yes. In <a href="/settings/privacy">Privacy settings</a>, turn off <strong>Search engine indexing</strong>.</p>
    </details>

    <h2>Security</h2>
    <details>
        <summary>How do I keep my account secure?</summary>
        <ul>
            <li>Use a strong password you don't use anywhere else, and never share it.</li>
            <li>Log out on shared computers.</li>
            <li>Turn on <a href="/settings/security/two-factor">two-factor authentication</a>.</li>
            <li>Check <a href="/settings/security/sessions">where you are signed in</a> and your <a href="/settings/security/activity">account activity</a>.</li>
        </ul>
    </details>
    <details>
        <summary>Someone else is using my account. What do I do?</summary>
        <p>Change your <a href="/settings/password">password</a> right away and review <a href="/settings/security/sessions">where you are signed in</a>. Then <a href="/site/contact">contact the admins</a>.</p>
    </details>

    <h2>Move to another server</h2>
    <details>
        <summary>How do I migrate my account?</summary>
        <p>Your old account must be on Pixelfed, Mastodon or another server that supports <a href="https://docs.joinmastodon.org/spec/activitypub/#Move" rel="noopener">account moves</a>. Start by adding your old account as an alias in <a href="/settings/aliases">Account aliases</a>, then follow the steps in <a href="/settings/migration">Migration</a>. Read more about <a href="/site/kb/account-migration">account migration</a>.</p>
    </details>
    <details>
        <summary>How long does a migration take?</summary>
        <p>Usually a few hours. If it takes longer than a day, <a href="/site/contact">contact the admins</a>.</p>
    </details>

    <h2>Take a break or leave</h2>
    <details>
        <summary>How do I deactivate my account?</summary>
        <p>Deactivating hides your profile, posts, comments and likes until you log back in.</p>
        <ol>
            <li>Go to <a href="/settings/security">Security settings</a>.</li>
            <li>Under <strong>Danger zone</strong>, select <strong>Deactivate account</strong>.</li>
            <li>Confirm with your password.</li>
        </ol>
    </details>
    @if (config('pixelfed.account_deletion'))
        <details>
            <summary>How do I delete my account?</summary>
            @if ($deleteAfter)
                <p>Deleting your account <strong>permanently removes</strong> your profile, posts, comments, likes and followers after {{ (int) $deleteAfter }} days. Log in during that time to cancel.</p>
            @else
                <p>Deleting your account <strong>permanently removes</strong> your profile, posts, comments, likes and followers.</p>
            @endif
            <p>Your username can't be used again on this server, and deleted accounts can't be restored. If you only want a break, deactivate your account instead.</p>
            <ol>
                <li>Go to <a href="/settings/security">Security settings</a>.</li>
                <li>Under <strong>Danger zone</strong>, select <strong>Delete account</strong>.</li>
                <li>Confirm with your password.</li>
            </ol>
        </details>
    @endif
</div>
@endsection
