@props(['manifest' => false])
@if ($tab = \App\Services\BrandingService::icon('tab'))
    <link rel="icon" type="image/png" href="{{ $tab }}" sizes="48x48">
@else
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="/img/pwa/icon.svg">
@endif
    <link rel="apple-touch-icon" href="{{ \App\Services\BrandingService::icon('touch') ?? '/img/pwa/apple-touch-icon.png' }}">
@if ($manifest)
    <link rel="manifest" href="/manifest.json">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ \App\Services\WebUiMeta::siteName() }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
@endif
