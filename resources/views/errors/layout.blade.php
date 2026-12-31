@php
    $siteName = config_cache('app.name') ?: 'Pixelfed';
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ $siteName }}</title>
    <x-app-icons />
    <style>
        :root {
            color-scheme: light dark;
            --bg: var(--color-bg, #ffffff);
            --page: var(--color-tile, #f5f5f7);
            --surface: var(--color-surface, #ffffff);
            --tile: var(--color-tile, #f5f5f7);
            --ink: var(--color-ink, #111113);
            --ink-soft: var(--color-ink-soft, #3a3a3c);
            --mute: var(--color-mute, #6e6e73);
            --line: var(--color-line, #e5e5ea);
            --accent: var(--color-accent, #0066cc);
            --button: var(--color-primary, var(--ink));
            --on-button: var(--color-on-primary, var(--bg));
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: var(--color-bg, #0b0b0c);
                --page: var(--color-bg, #0b0b0c);
                --surface: var(--color-surface, #1c1c1e);
                --tile: var(--color-tile, #161617);
                --ink: var(--color-ink, #f5f5f7);
                --ink-soft: var(--color-ink-soft, #d2d2d7);
                --mute: var(--color-mute, #a1a1a6);
                --line: var(--color-line, #2c2c2e);
                --accent: var(--color-accent, #4da3ff);
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: max(2.5rem, env(safe-area-inset-top)) 20px max(1.5rem, env(safe-area-inset-bottom));
            background: var(--page);
            color: var(--ink);
            font: 15px/1.45 "Inter Variable", Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; }
        .brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            margin-bottom: 32px;
            text-decoration: none;
        }
        .brand img, .brand svg { width: 48px; height: 48px; }
        .brand .hidden { display: none; }
        @media (prefers-color-scheme: dark) {
            .brand .dark\:hidden { display: none; }
            .brand .dark\:block { display: block; }
        }
        .brand span { font-size: 20px; font-weight: 700; letter-spacing: -0.03em; }
        main {
            width: 100%;
            max-width: 420px;
            padding: 36px;
            border: 1px solid var(--line);
            border-radius: 28px;
            background: var(--surface);
            text-align: center;
        }
        .code {
            display: inline-block;
            margin: 0 0 16px;
            padding: 4px 12px;
            border-radius: 999px;
            background: var(--tile);
            color: var(--mute);
            font-size: 13px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            letter-spacing: 0.02em;
        }
        h1 { margin: 0 0 8px; font-size: 22px; line-height: 1.2; letter-spacing: -0.03em; }
        .message { margin: 0; color: var(--mute); }
        .message a { color: var(--accent); font-weight: 600; text-decoration: none; }
        .actions { display: flex; flex-direction: column; gap: 12px; margin-top: 28px; }
        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 52px;
            padding: 0 24px;
            border-radius: 999px;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
        }
        .button.primary { background: var(--button); color: var(--on-button); }
        .button.quiet { background: var(--tile); color: var(--ink); }
        details { margin-top: 24px; text-align: left; font-size: 13px; color: var(--mute); }
        summary { cursor: pointer; font-weight: 600; text-align: center; }
        details p { margin: 12px 0 8px; }
        textarea {
            width: 100%;
            min-height: 96px;
            padding: 12px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: var(--tile);
            color: var(--ink-soft);
            font: 12px/1.4 ui-monospace, SFMono-Regular, Menlo, monospace;
            resize: vertical;
            word-break: break-all;
        }
        footer { margin-top: 40px; font-size: 13px; color: var(--mute); }
        footer a { text-decoration: none; }
        @media (max-width: 480px) {
            body { justify-content: flex-start; background: var(--bg); }
            main { padding: 0; border: 0; background: transparent; }
        }
    </style>
    <x-brand-css :follow-system="true" />
</head>
<body>
    <a href="/" class="brand">
        <x-auth.mark />
        <span>{{ $siteName }}</span>
    </a>

    <main>
        @hasSection('code')
            <p class="code">@yield('code')</p>
        @endif
        <h1>@yield('heading')</h1>
        <p class="message">@yield('message')</p>
        @php
            $actions = $__env->hasSection('actions') ? trim($__env->yieldContent('actions')) : null;
        @endphp
        @if ($actions === null)
            <div class="actions">
                <a href="/" class="button primary">{{ __('Go home') }}</a>
            </div>
        @elseif ($actions !== '')
            <div class="actions">{!! $actions !!}</div>
        @endif
        @yield('details')
    </main>

    <footer>
        <a href="/site/about">{{ __('About') }}</a> &middot; <a href="/site/help">{{ __('Help') }}</a> &middot; <a href="https://pixelfed.org" rel="noopener">{{ __('Powered by Pixelfed') }}</a>
    </footer>
</body>
</html>
