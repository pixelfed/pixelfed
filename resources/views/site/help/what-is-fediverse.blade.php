@extends('layouts.docs')

@section('title', __('helpcenter.whatIsTheFediverse'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'The fediverse is a network of independent servers that can talk to each other.')
@section('description', 'What the fediverse is and how '.config('pixelfed.domain.app').' fits into it.')

@section('content')
<div class="prose-doc">
    <p>{{ config('pixelfed.domain.app') }} is one server in the fediverse. Other servers run Pixelfed, Mastodon, Loops and many other apps. Because they all speak the same open protocol, ActivityPub, you can follow and talk to people on any of them from your account here.</p>

    <h2>Your address</h2>
    <p>Your full address includes the server, like an email address. For example, if your username is <code>alex</code>, people on other servers can find you as <code>@alex&#64;{{ config('pixelfed.domain.app') }}</code>.</p>

    <h2>Following people on other servers</h2>
    <p>Search for their full address, like <code>@name&#64;example.social</code>, and follow them like anyone else.</p>

    <h2>Who is in charge?</h2>
    <p>Each server has its own admins and rules. The admins of {{ config('pixelfed.domain.app') }} decide what is allowed here and which servers this one connects to. Read more on the <a href="/site/fediverse">Fediverse</a> page.</p>
</div>
@endsection
