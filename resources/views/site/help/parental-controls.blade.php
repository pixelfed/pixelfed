@extends('layouts.docs')

@php
    $enabled = (bool) config('instance.parental_controls.enabled');
    $max = (int) config('instance.parental_controls.limits.max_children');
@endphp

@section('title', __('Parental controls'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Create an account for your child that you manage, and choose what they can do.')
@section('description', 'How to create and manage a child account with parental controls.')

@section('content')
<div class="prose-doc">
    @unless ($enabled)
        <p><strong>Parental controls are turned off on this server.</strong></p>
    @endunless

    <p>A child account is linked to yours. You decide whether your child can:</p>
    <ul>
        <li>Post, comment, like, share and follow</li>
        <li>Save bookmarks, post stories and make collections</li>
        <li>Browse the public feeds and Discover</li>
        <li>Send and receive direct messages</li>
        <li>Interact with people on other servers</li>
    </ul>
    <p>You can also keep the account private and hide sensitive content. You can change these choices at any time.</p>

    @if ($enabled)
        <details>
            <summary>How do I create a child account?</summary>
            <ol>
                <li>Go to <a href="/settings/parental-controls">Parental controls</a> in your settings and select <strong>Add child</strong>.</li>
                <li>Choose what your child is allowed to do.</li>
                <li>Enter your child's email address and confirm with your password.</li>
                <li>Your child opens the invite email, checks that your username is in it and selects <strong>Accept invite</strong>.</li>
                <li>Your child picks a name, username and password to finish setting up the account.</li>
            </ol>
        </details>
        <details>
            <summary>How many child accounts can I manage?</summary>
            <p>Up to <strong>{{ $max }}</strong> on this server.</p>
        </details>
        <details>
            <summary>How do I stop managing an account?</summary>
            <p>Open the child account in <a href="/settings/parental-controls">Parental controls</a> and select <strong>Stop managing</strong>.</p>
        </details>
    @endif
</div>
@endsection
