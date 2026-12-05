@extends('layouts.docs')

@php
    $topics = [
        ['href' => '/site/kb/getting-started', 'title' => __('helpcenter.gettingStarted'), 'items' => ['How do I create an account?', 'Why can\'t I change my username?']],
        ['href' => '/site/kb/sharing-media', 'title' => __('helpcenter.sharingMedia'), 'items' => ['How do I create a post?', 'How do I describe a photo?']],
        ['href' => '/site/kb/your-profile', 'title' => __('helpcenter.profile'), 'items' => ['How do I make my account private?', 'How do I delete my account?']],
        ['href' => '/site/kb/hashtags', 'title' => __('helpcenter.hashtags'), 'items' => ['How do I follow a hashtag?', 'Who can find my posts?']],
        ['href' => '/site/kb/discover', 'title' => __('helpcenter.discover'), 'items' => ['How does Discover pick posts?', 'How do I find people on other servers?']],
        ['href' => '/site/kb/timelines', 'title' => __('helpcenter.timelines'), 'items' => ['What is the Local feed?', 'How do I keep posts out of public feeds?']],
        ['href' => '/site/kb/direct-messages', 'title' => __('helpcenter.directMessages'), 'items' => ['How do I send a message?', 'Who can message me?']],
        ['href' => '/site/kb/safety-tips', 'title' => __('helpcenter.safetyTips'), 'items' => ['How do I block someone?', 'How do I report a post?']],
    ];
    $contact = config('instance.contact.enabled') || config('instance.email');
@endphp

@section('title', __('helpcenter.helpcenter'))
@section('lead', __('Answers to common questions about using :app.', ['app' => config_cache('app.name') ?: 'Pixelfed']))
@section('description', __('Answers to common questions about using :app.', ['app' => config_cache('app.name') ?: 'Pixelfed']))

@section('content')
<ul class="grid gap-3 sm:grid-cols-2">
    @foreach ($topics as $topic)
        <li>
            <a href="{{ $topic['href'] }}" class="flex h-full flex-col gap-3 rounded-[22px] bg-tile p-6 transition-colors hover:bg-screen">
                <span class="font-display text-title-sm">{{ $topic['title'] }}</span>
                <span class="flex flex-col gap-1 text-[15px] text-ink-soft">
                    @foreach ($topic['items'] as $item)
                        <span>{{ $item }}</span>
                    @endforeach
                </span>
            </a>
        </li>
    @endforeach
</ul>

<div class="mt-10 flex flex-col gap-2 rounded-[22px] border border-line p-6">
    <h2 class="font-display text-title-sm">{{ __('Still need help?') }}</h2>
    <p class="text-[15px] text-mute">
        @if ($contact)
            {!! __('Read the :guidelines, or :contact.', [
                'guidelines' => '<a href="/site/kb/community-guidelines" class="font-semibold text-accent">'.e(__('community guidelines')).'</a>',
                'contact' => '<a href="/site/contact" class="font-semibold text-accent">'.e(__('contact the admins')).'</a>',
            ]) !!}
        @else
            {!! __('Read the :guidelines for this server.', [
                'guidelines' => '<a href="/site/kb/community-guidelines" class="font-semibold text-accent">'.e(__('community guidelines')).'</a>',
            ]) !!}
        @endif
    </p>
</div>
@endsection
