@extends('errors.layout')

@php
    $header = config('instance.page.503.header');
    $body = config('instance.page.503.body');
@endphp

@section('code', '503')
@section('title', __('Service unavailable'))
@section('heading'){!! $header ?: e(__('Back soon')) !!}@endsection
@section('message'){!! $body ?: e(__('We are doing some maintenance. Try again in a little while.')) !!}@endsection

@section('actions')
@endsection
