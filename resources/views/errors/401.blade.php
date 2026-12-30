@extends('errors.layout')

@section('code', '401')
@section('title', __('Log in to continue'))
@section('heading', __('Log in to continue'))
@section('message', __('You need to be logged in to see this page.'))

@section('actions')
    <a href="/login" class="button primary">{{ __('Log in') }}</a>
    <a href="/" class="button quiet">{{ __('Go home') }}</a>
@endsection
