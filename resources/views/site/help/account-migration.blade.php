@extends('layouts.docs')

@section('title', __('Account migration'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Move your followers from one server to another.')
@section('description', 'How to move your account to or from '.config('pixelfed.domain.app').'.')

@section('content')
<div class="prose-doc">
    @unless ((bool) config_cache('federation.migration'))
        <p><strong>Account migration is not available on this server.</strong></p>
    @endunless

    <p>Migration moves your followers to a new account, for example if you prefer another server's community or rules. Your old account then points people to the new one.</p>

    <h2>Moving to {{ config('pixelfed.domain.app') }}</h2>
    <ol>
        <li>Add your old account's address in <a href="/settings/aliases">Account aliases</a> here.</li>
        <li>Start the move from your old server's settings.</li>
    </ol>

    <h2>Moving away</h2>
    <ol>
        <li>On your new server, add this account as an alias.</li>
        <li>Start the move here in <a href="/settings/migration">Migration</a>.</li>
    </ol>

    <p>It can take a few hours for followers to move. Posts move only between Pixelfed servers that support it and have it turned on.</p>
</div>
@endsection
