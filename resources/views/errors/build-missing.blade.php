@extends('errors.layout')

@section('code', '503')
@section('title', __('Service unavailable'))
@section('heading', __('Back soon'))
@section('message', __('This server is finishing an update. Try again in a few minutes.'))

@section('actions')
@endsection

@section('details')
    <details>
        <summary>{{ __('Running this server?') }}</summary>
        <p>{{ __('The web interface has not been built yet. In the Pixelfed folder, run:') }}</p>
        <textarea readonly aria-label="{{ __('Build commands') }}">npm ci
npm run build</textarea>
    </details>
@endsection
