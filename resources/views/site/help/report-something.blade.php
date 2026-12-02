@extends('layouts.docs')

@section('title', __('helpcenter.reportSomething'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Let the admins know about posts or comments that break the rules.')
@section('description', 'How to report content to the admins of '.config('pixelfed.domain.app').'.')

@section('content')
<div class="prose-doc">
    <h2>Report a post</h2>
    <ol>
        <li>Open the <strong>More</strong> menu on the post.</li>
        <li>Select <strong>Report</strong>.</li>
        <li>Choose a reason and add details if you like.</li>
    </ol>
    <p>The person you report isn't told who reported them.</p>

    <h2>What happens next</h2>
    <p>The admins of {{ config('pixelfed.domain.app') }} review every report against the <a href="/site/kb/community-guidelines">community guidelines</a>. They may remove the content, limit the account or take no action. If the content is from another server, the admins may also limit or block that server.</p>

    <h2>Something else?</h2>
    <p>For problems that a report doesn't cover, <a href="/site/contact">contact the admins</a>. If someone is in danger, contact your local emergency services.</p>
</div>
@endsection
