@extends('layouts.docs')

@php
    $curated = (bool) config_cache('instance.curated_registration.enabled');
    $open = (bool) config_cache('pixelfed.open_registration');
@endphp

@section('title', __('Curated onboarding'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'On this server, people apply to join and the admins review each application.')
@section('description', 'How applying to join works, what happens after you apply and how to fix common errors.')

@section('content')
<div class="prose-doc">
    @unless ($curated)
        @if ($open)
            <p><strong>This server does not use curated onboarding. Anyone can <a href="/register">create an account</a>.</strong></p>
        @else
            <p><strong>This server does not use curated onboarding right now.</strong></p>
        @endif
    @endunless

    <p>Curated onboarding helps the admins welcome people who are a good fit for the community. Tell us a little about yourself and why you want to join.</p>

    @if ($curated && ! auth()->check())
        <p><a href="{{ route('auth.curated-onboarding') }}"><strong>Apply to join</strong></a></p>
    @endif

    <h2>How it works</h2>
    <ol>
        <li><strong>Apply.</strong> Choose a username, enter your email and write a short note about why you want to join.</li>
        <li><strong>Confirm your email.</strong> We send you a link to make sure the address is yours.</li>
        <li><strong>Review.</strong> The admins read your application. If they need more information, they email you a link where you can reply.</li>
        <li><strong>Decision.</strong> If you're approved, you get an email with steps to activate your account. If not, we let you know.</li>
    </ol>

    <h2>Common questions</h2>
    <details>
        <summary>"You have re-attempted too many times."</summary>
        <p>You tried to confirm your email too many times. This usually means the confirmation emails are not reaching you. <a href="/site/contact">Contact the admins</a> and mention that you can't confirm your email.</p>
    </details>
    <details>
        <summary>I haven't received the confirmation email.</summary>
        <p>Check your spam folder and wait a few minutes. You can ask for a new email from the <a href="/auth/sign_up/resend-confirmation">resend page</a>.</p>
    </details>
    <details>
        <summary>"Email is invalid."</summary>
        <p>The admins don't accept addresses from that email provider. Try a different address.</p>
    </details>
    <details>
        <summary>"The username has already been taken."</summary>
        <p>Someone is using that username, or a deleted account used it before. Pick a different one.</p>
    </details>
    <details>
        <summary>"Username is invalid."</summary>
        <p>Usernames must start with a letter or number and can contain only one dash (-), period (.) or underscore (_).</p>
    </details>
    <details>
        <summary>"The reason must be at least 20 characters."</summary>
        <p>Your note needs to be between 20 and 1,000 characters.</p>
    </details>
    <details>
        <summary>My application was not approved. What now?</summary>
        <p>A decision is about fit at a particular time, not about you. You can apply again later with more detail about what you'd like to share here. Please don't send repeated applications, as the admins review every one by hand. If you'd like feedback, <a href="/site/contact">contact the admins</a> with a short, polite message.</p>
    </details>
</div>
@endsection
