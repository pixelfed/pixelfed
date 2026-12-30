@extends('layouts.auth')

@section('title', __('Email confirmed'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => 4])

    @include('auth.curated-register.partials.done', [
        'title' => __('Email confirmed!'),
        'lead' => __('Our admin team will review your application. Most applications are processed within 24 to 48 hours, and we will email you when your account is ready.'),
        'body' => __('If they need more information, we will email you a link where you can reply.'),
    ])
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
