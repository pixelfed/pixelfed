@php
    $meta ??= \App\Services\WebUiMeta::basic();
    $themeColors = \App\Services\BrandingService::themeColors();
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $meta->title }}</title>
@if ($meta->description)
    <meta name="description" content="{{ $meta->description }}">
@endif
@if ($meta->robots)
    <meta name="robots" content="{{ $meta->robots }}">
@endif
@if ($meta->canonical)
    <link rel="canonical" href="{{ $meta->canonical }}">
@endif
    <meta property="og:site_name" content="{{ $meta->siteName }}">
    <meta property="og:title" content="{{ $meta->ogTitle ?? $meta->title }}">
    <meta property="og:type" content="{{ $meta->type }}">
@if ($meta->canonical)
    <meta property="og:url" content="{{ $meta->canonical }}">
@endif
@if ($meta->description)
    <meta property="og:description" content="{{ $meta->description }}">
@endif
@if ($meta->image)
    <meta property="og:image" content="{{ $meta->image }}">
@if ($meta->imageAlt)
    <meta property="og:image:alt" content="{{ $meta->imageAlt }}">
@endif
@endif
    <meta name="twitter:card" content="{{ $meta->card }}">
@foreach ($meta->properties as $property => $content)
    <meta property="{{ $property }}" content="{{ $content }}">
@endforeach
@foreach ($meta->links as $link)
    <link rel="{{ $link['rel'] }}"{!! isset($link['type']) ? ' type="'.e($link['type']).'"' : '' !!} href="{{ $link['href'] }}"{!! isset($link['title']) ? ' title="'.e($link['title']).'"' : '' !!}>
@endforeach
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="{{ $themeColors['light'] }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $themeColors['dark'] }}" media="(prefers-color-scheme: dark)">
    <x-app-icons :manifest="true" />
    <script>
        (function () {
            var root = document.documentElement;
            var theme = null;
            var layout = null;
            try {
                theme = localStorage.getItem('pf:theme');
                layout = localStorage.getItem('pf:layout');
            } catch (e) {}
            var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            root.dataset.theme = dark ? 'dark' : 'light';
            root.dataset.layout = layout === 'dock' ? 'dock' : 'rail';
            if (theme === 'light' || theme === 'dark') {
                document.querySelectorAll('meta[name="theme-color"]').forEach(function (meta) {
                    meta.setAttribute('content', dark ? '{{ $themeColors['dark'] }}' : '{{ $themeColors['light'] }}');
                    meta.removeAttribute('media');
                });
                document.querySelector('meta[name="color-scheme"]').setAttribute('content', theme);
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/main.ts'])
    <x-brand-css />
</head>
<body>
    <div
        id="app"
        data-base="{{ $base ?? '/' }}"
        data-name="{{ $meta->siteName }}"
        data-brand="{{ json_encode(\App\Services\BrandingService::frontend(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
        data-domain="{{ config('pixelfed.domain.app') }}"
        data-guest="{{ auth()->check() ? '0' : '1' }}"
        data-landing="{{ auth()->check() ? '' : \App\Services\LandingLayoutService::layout() }}"
        data-welcome="{{ auth()->check() && \App\Services\StarterKitPickService::shouldWelcome(auth()->user()) ? '1' : '0' }}"
        data-remote-kits="{{ \App\Services\RemoteStarterKitService::enabled() ? '1' : '0' }}"
        data-intents="{{ \App\Services\ActivityIntentService::enabled() ? '1' : '0' }}"
        data-build="{{ \App\Services\WebUiBuildService::current() }}"
        data-story-link-followers="{{ \App\Services\StoryService::linkMinFollowers() }}"
        data-reduce-motion="{{ auth()->check() && (\App\Services\AccountService::getAccountSettings(auth()->user()->profile_id)['reduce_motion'] ?? false) ? '1' : '0' }}"
        data-static-header="{{ config_cache('instance.static_header.default') ? '1' : '0' }}"
        data-static-header-locked="{{ config_cache('instance.static_header.locked') ? '1' : '0' }}"
    ></div>
</body>
</html>
