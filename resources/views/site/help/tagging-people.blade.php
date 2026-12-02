@extends('layouts.docs')

@section('title', __('helpcenter.taggingPeople'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Tag people in your photos without mentioning them in the caption.')
@section('description', 'How tagging people in posts works.')

@section('content')
<div class="prose-doc">
    <ul>
        <li>You can tag up to 10 people in a post.</li>
        <li>You can only tag people on this server with public accounts who haven't blocked you.</li>
        <li>Tagged people get a notification and can remove the tag.</li>
        <li>Only tag people you know.</li>
    </ul>
</div>
@endsection
