@extends('errors.layout')

@section('title', $title ?? __('Not available'))
@section('heading', $title ?? __('This page is not available'))
@section('message', $body ?? __('The link may be broken, or the page may have been removed.'))
