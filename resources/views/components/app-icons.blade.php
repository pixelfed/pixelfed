@props(['manifest' => false])
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="/img/pwa/icon.svg">
    <link rel="apple-touch-icon" href="/img/pwa/apple-touch-icon.png">
@if ($manifest)
    <link rel="manifest" href="/manifest.json">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ \App\Services\WebUiMeta::siteName() }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
@endif
