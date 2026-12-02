@extends('errors.layout')

@section('code', '429')
@section('title', __('Too many requests'))
@section('heading', __('Slow down a little'))
@section('message', __('You sent too many requests in a short time. Wait a minute and try again.'))
