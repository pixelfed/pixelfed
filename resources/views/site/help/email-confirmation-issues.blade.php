@extends('layouts.docs')

@section('title', __('Email confirmation issues'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'If an email confirmation link brought you here, one of these is probably why.')
@section('description', 'Why an email confirmation link may not work.')

@section('content')
<div class="prose-doc">
    <ul>
        <li>The link was already used.</li>
        <li>The link expired. Confirmation links work for 24 hours.</li>
        <li>You are logged in to a different account. Log out, or open the link in another browser.</li>
        <li>The account was deleted, or its email address changed.</li>
    </ul>
    <p>You can ask for a new link from <a href="/settings/email">Email settings</a>.</p>
</div>
@endsection
