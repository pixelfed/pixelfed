@extends('errors.layout')

@php
    $payload = null;
    if (isset($exception) && $exception instanceof \Throwable && $exception->getMessage() !== '') {
        try {
            $payload = encrypt('exception_report:'.$exception->getMessage());
        } catch (\Throwable $e) {
            $payload = null;
        }
    }
@endphp

@section('code', '500')
@section('title', __('Something went wrong'))
@section('heading', __('Something went wrong'))
@section('message', __('We could not process your request. Try again in a little while.'))

@if ($payload)
    @section('details')
        <details>
            <summary>{{ __('Diagnostic details') }}</summary>
            <p>{{ __('Share this with the admins to help them find the problem.') }}</p>
            <textarea readonly aria-label="{{ __('Diagnostic details') }}">{{ $payload }}</textarea>
        </details>
    @endsection
@endif
