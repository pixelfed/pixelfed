@extends('layouts.auth')

@section('title', __('Check your inbox'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 3])

    @include('auth.curated-register.partials.done', [
        'icon' => 'mail-outline',
        'title' => __('Check your inbox'),
        'lead' => __('We sent a new confirmation link. Open it so the admins can review your application.'),
        'body' => __('The link expires after 24 hours.'),
    ])
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
