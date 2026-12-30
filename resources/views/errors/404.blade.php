@extends('errors.layout')

@php
    $header = config('instance.page.404.header');
    $body = config('instance.page.404.body');
@endphp

@section('code', '404')
@section('title', __('Page not found'))
@section('heading'){!! $header ?: e(__('This page is not available')) !!}@endsection
@section('message'){!! $body ?: e(__('The link may be broken, or the page may have been removed.')) !!}@endsection

@if (is_string($body) && str_contains($body, '<a'))
    @section('actions')
    @endsection
@endif
