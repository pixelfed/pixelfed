<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $meta['title'] }}</title>
    @if(! empty($meta['description']))
    <meta name="description" content="{{ $meta['description'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    @endif
    @if(! empty($meta['robots']))
    <meta name="robots" content="{{ $meta['robots'] }}">
    @endif
    <link rel="canonical" href="{{ $meta['canonical'] }}">
    <meta property="og:site_name" content="{{ config('app.name', 'Pixelfed') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:url" content="{{ $meta['canonical'] }}">
    @if(! empty($meta['image']))
    <meta property="og:image" content="{{ $meta['image'] }}">
    <meta name="twitter:card" content="summary_large_image">
    @endif
    @if(! empty($meta['rss']))
    <link rel="alternate" type="application/rss+xml" title="{{ $meta['name'] }}" href="{{ $meta['rss'] }}">
    @endif
    <meta name="theme-color" content="{{ $meta['background'] }}">
    <link rel="icon" type="image/png" href="/img/favicon.png?v=2">
    <style>html{background:{{ $meta['background'] }};color:{{ $meta['text'] }};color-scheme:{{ $meta['scheme'] }}}</style>
    @vite('resources/js/portfolio/main.ts')
</head>
<body>
    <div id="portfolio"></div>
    <script>window.__PORTFOLIO__ = @json($payload);</script>
    <noscript>
        <main style="max-width:960px;margin:0 auto;padding:48px 24px;font-family:system-ui,sans-serif">
            <h1>{{ $meta['name'] }}</h1>
            @if(! empty($meta['description']))
            <p>{{ $meta['description'] }}</p>
            @endif
            @foreach(($payload['feed']['data'] ?? []) as $post)
                @if(! $post['sensitive'] && ! empty($post['media']))
                <img src="{{ $post['media'][0]['preview_url'] }}" alt="{{ $post['media'][0]['description'] ?? '' }}" loading="lazy" style="width:100%;max-width:300px;height:auto">
                @endif
            @endforeach
        </main>
    </noscript>
</body>
</html>
