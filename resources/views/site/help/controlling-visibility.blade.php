@extends('layouts.docs')

@section('title', __('helpcenter.controllingVisibility'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Choose who can see each post, or make your whole account private.')
@section('description', 'Post audiences, private accounts and other privacy settings.')

@section('content')
<div class="prose-doc">
    <h2>Post audiences</h2>
    <p>Pick an audience when you share a post:</p>
    <dl>
        <dt>Public</dt>
        <dd>Anyone can see it, including people on other servers and people who aren't logged in. It can appear in the Local and Network feeds, hashtag pages and trending posts.</dd>
        <dt>Unlisted</dt>
        <dd>Anyone with the link can see it, and it shows on your profile, but it stays out of public feeds, hashtag pages and trending posts.</dd>
        <dt>Followers only</dt>
        <dd>Only your followers can see it. Nobody can share it.</dd>
    </dl>

    <h2>Private accounts</h2>
    <p>Turn on <strong>Private account</strong> in <a href="/settings/privacy">Privacy settings</a> to approve each new follower. Only your followers can see your posts, stories and collections.</p>

    <h2>More privacy settings</h2>
    <p>In <a href="/settings/privacy">Privacy settings</a> you can also:</p>
    <ul>
        <li>Keep your profile out of search engines.</li>
        <li>Stop suggesting your account to other people.</li>
        <li>Hide your follower and following counts.</li>
        <li>Choose who can message you.</li>
        <li>Turn off embeds of your posts on other websites.</li>
    </ul>
</div>
@endsection
