@extends('layouts.docs')

@section('title', __('Instance actor'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'A special account this server uses to fetch content from other servers securely.')
@section('description', 'What the instance actor account is and why it exists.')

@section('content')
<div class="prose-doc">
    <h2>For server admins</h2>
    <p>If you found this address in a request or a profile, this account signs requests to fetch content from your server (HTTP Signatures). This lets your server enforce domain blocks against {{ config('pixelfed.domain.app') }}.</p>

    <h2>Good to know</h2>
    <ul>
        <li>The instance actor doesn't appear in search results.</li>
        <li>You can't follow it, and it doesn't follow anyone.</li>
        <li>It never posts or shares content from people on this server.</li>
    </ul>
</div>
@endsection
