@extends('layouts.auth')

@section('title', __('Apply to join'))
@section('wide', true)

@section('content')
    @include('auth.curated-register.partials.layout-steps', ['step' => $step])

    @if ($step === 1)
        @include('auth.curated-register.partials.step-1')
    @elseif ($step === 2)
        @include('auth.curated-register.partials.step-2')
    @else
        @include('auth.curated-register.partials.step-3')
    @endif
@endsection

@section('after')
    @include('auth.curated-register.partials.links')
@endsection
