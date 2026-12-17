@extends('layouts.docs')

@php
    $limit = fn ($value) => (int) $value === -1 ? __('Unlimited') : number_format((int) $value);
    $yes = __('Yes');
    $no = __('No');
@endphp

@section('title', __('Import from Instagram'))
@section('eyebrow', __('helpcenter.helpcenter'))
@section('lead', 'Bring your photos, captions and hashtags over from Instagram.')
@section('description', 'How to import your posts from an Instagram data export.')

@section('content')
<div class="prose-doc">
    @unless ((bool) config_cache('pixelfed.import.instagram.enabled'))
        <p><strong>Importing from Instagram is turned off on this server.</strong></p>
    @endunless

    <h2>Get your data from Instagram</h2>
    <ol>
        <li>Request a download of your information in <a href="https://www.instagram.com/download/request" rel="noopener">Instagram's Accounts Center</a>. <strong>Choose the JSON format.</strong></li>
        <li>Wait for Instagram to email you a download link.</li>
        <li>Download the .zip file.</li>
        <li>Open <a href="/settings/import">Import</a> in your settings and follow the steps.</li>
    </ol>

    <h2>Limits on this server</h2>
    <table>
        <tbody>
            <tr>
                <th scope="row">Posts per account</th>
                <td>{{ $limit(config('import.instagram.limits.max_posts')) }}</td>
            </tr>
            <tr>
                <th scope="row">Imports per day</th>
                <td>{{ $limit(config('import.instagram.limits.max_attempts')) }}</td>
            </tr>
            <tr>
                <th scope="row">Videos</th>
                <td>{{ config('import.instagram.allow_video_posts') ? $yes : $no }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Who can import</h2>
    <table>
        <tbody>
            <tr>
                <th scope="row">Admins only</th>
                <td>{{ config('import.instagram.permissions.admins_only') ? $yes : $no }}</td>
            </tr>
            <tr>
                <th scope="row">Admins and people they follow only</th>
                <td>{{ config('import.instagram.permissions.admin_follows_only') ? $yes : $no }}</td>
            </tr>
            <tr>
                <th scope="row">Minimum account age</th>
                <td>{{ trans_choice(':count day|:count days', (int) config('import.instagram.permissions.min_account_age'), ['count' => (int) config('import.instagram.permissions.min_account_age')]) }}</td>
            </tr>
            <tr>
                <th scope="row">Minimum followers</th>
                <td>{{ number_format((int) config('import.instagram.permissions.min_follower_count')) }}</td>
            </tr>
        </tbody>
    </table>
</div>
@endsection
