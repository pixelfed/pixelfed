@extends('layouts.docs')

@section('title', __('site.opensource'))
@section('eyebrow', config('pixelfed.domain.app'))
@section('description', __('site.open_source_in_pixelfed'))

@section('content')
<div class="prose-doc">
    <p>{{ __('site.the_software_that_powers_this_website_is_called') }} <a href="https://pixelfed.org" rel="noopener">Pixelfed</a> {{ __('site.and_anyone_can') }} <a href="https://github.com/pixelfed/pixelfed" rel="noopener">{{ __('site.download') }}</a> {{ __('site.opensource.or') }} <a href="https://github.com/pixelfed/pixelfed" rel="noopener">{{ __('site.view') }}</a> {{ __('site.the_source_code_and_run_their_own_instance') }}</p>
    <p>This server runs Pixelfed {{ config('pixelfed.version') }}.</p>

    <h2>For developers</h2>
    <p>Pixelfed supports the Mastodon client API, so many Mastodon apps work here too. Read the <a href="https://docs.pixelfed.org" rel="noopener">Pixelfed documentation</a> to build your own.</p>
    @if ((bool) config_cache('pixelfed.oauth_enabled'))
        <p>Create apps and access tokens in <a href="/settings/developers">Developer settings</a>.</p>
    @endif
</div>
@endsection
