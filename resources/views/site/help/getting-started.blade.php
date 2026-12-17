@extends('layouts.docs')

@section('title', __('helpcenter.gettingStarted'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Welcome to '.(config_cache('app.name') ?: 'Pixelfed').'. Here is how to set up your account and find your way around.')
@section('description', 'How to create an account, update your profile and get started.')

@section('content')
<div class="prose-doc">
    <details>
        <summary>How do I create an account?</summary>
        <ol>
            <li>Go to <a href="{{ config('app.url') }}">{{ config('pixelfed.domain.app') }}</a>.</li>
            <li>Select <strong>Create account</strong>.</li>
            <li>Enter your email address, username and password.</li>
            @if ((bool) config_cache('pixelfed.enforce_email_verification'))
                <li>Open the confirmation email we send you. It can take a few minutes to arrive.</li>
            @endif
        </ol>
        @unless ((bool) config_cache('pixelfed.open_registration'))
            <p>This server is not open for new accounts right now.</p>
        @endunless
    </details>
    <details>
        <summary>How do I update my name, bio or email?</summary>
        <p>Open <a href="/settings/profile/edit">Edit profile</a> in Settings to add your name, bio, website and pronouns. Your email address is under <a href="/settings/email">Email</a> in <strong>Account</strong>.</p>
    </details>
    <details>
        <summary>The username I want is taken. What can I do?</summary>
        <p>Add underscores, dashes or numbers to make it unique. Usernames can't be reused, even if the account looks inactive.</p>
    </details>
    <details>
        <summary>Why can't I change my username?</summary>
        <p>Pixelfed is part of the <a href="/site/fediverse">fediverse</a>, and other servers identify you by your username. Changing it would break your follows and posts on those servers. To use a different username, create a new account and <a href="/site/kb/account-migration">move your followers</a> to it.</p>
    </details>
    <details>
        <summary>I got an email about an account I never created.</summary>
        <p>Someone may have typed your email address by mistake. <a href="/site/contact">Contact the admins</a> and ask them to remove your email from the account.</p>
    </details>
    <details>
        <summary>An account with my email already exists.</summary>
        <p>You may have signed up before. Try <a href="/password/reset">resetting your password</a>. If that doesn't work, <a href="/site/contact">contact the admins</a>.</p>
    </details>
</div>
@endsection
