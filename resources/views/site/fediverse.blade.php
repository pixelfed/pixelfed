@extends('layouts.docs')

@section('title', __('site.fediverse'))
@section('eyebrow', config('pixelfed.domain.app'))
@section('description', 'Fediverse '.__('site.is_a_portmanteau_of_federation_and_universe_etc'))

@section('content')
<div class="prose-doc">
    <p><a href="https://fediverse.info" rel="noopener">Fediverse</a> {{ __('site.is_a_portmanteau_of_federation_and_universe_etc') }}</p>
    <p>{{ config('pixelfed.domain.app') }} is part of it. You can follow people on other servers, and they can follow you, without creating new accounts. <a href="/site/kb/what-is-the-fediverse">Learn how it works</a>.</p>

    <h2>{{ __('site.supported_fediverse_projects') }}</h2>
    <p>{{ __('site.some_of_the_better_known_fediverse_projects_include') }}</p>
    <ul>
        <li><a href="https://joinmastodon.org" rel="noopener">Mastodon</a>: {{ __('site.a_federated_microblogging_alternative') }}</li>
        <li><a href="https://joinloops.org" rel="noopener">Loops</a>: short videos.</li>
        <li><a href="https://pixelfed.org" rel="noopener">Pixelfed</a>: photo sharing, the software running this server.</li>
    </ul>
</div>
@endsection
