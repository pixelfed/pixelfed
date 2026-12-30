@extends('layouts.docs')

@section('title', __('helpcenter.safetyTips'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'A few habits that help keep you and your posts safe.')
@section('description', 'Safety tips for using '.(config_cache('app.name') ?: 'Pixelfed').'.')

@section('content')
<div class="prose-doc">
    <h2>Know the rules</h2>
    <p>Read the <a href="/site/terms">terms of use</a> and <a href="/site/kb/community-guidelines">community guidelines</a> for this server.</p>

    <h2>Know the age requirement</h2>
    <p>You must be at least {{ (int) config('pixelfed.min_registration_age', 16) }} years old to use this server.</p>

    <h2>Choose who sees your posts</h2>
    <p>Pick an audience for each post, or make your whole account private so you approve every follower. See <a href="/site/kb/controlling-visibility">controlling visibility</a>.</p>

    <h2>Mute, block and report</h2>
    <p>Mute or block anyone you don't want to hear from, and report content that breaks the rules. See <a href="/site/kb/blocking-accounts">muting and blocking</a> and <a href="/site/kb/report-something">reporting</a>.</p>

    <h2>Protect your account</h2>
    <p>Use a unique password and turn on <a href="/settings/security/two-factor">two-factor authentication</a>.</p>
</div>
@endsection
