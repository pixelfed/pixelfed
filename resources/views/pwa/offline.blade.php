<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>Offline · {{ $name }}</title>
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <script>
        (function () {
            var theme = null;
            try {
                theme = localStorage.getItem('pf:theme');
            } catch (e) {}
            var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) {
                meta.setAttribute('content', dark ? '#0b0b0c' : '#ffffff');
            }
        })();
    </script>
    <style>
        :root {
            --bg: #ffffff;
            --ink: #111113;
            --mute: #6e6e73;
            --button: #111113;
            --on-button: #ffffff;
        }

        [data-theme="dark"] {
            --bg: #0b0b0c;
            --ink: #f5f5f7;
            --mute: #a1a1a6;
            --button: #f5f5f7;
            --on-button: #0b0b0c;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            height: 100%;
        }

        body {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 24px;
            background: var(--bg);
            color: var(--ink);
            font-family: "Inter Variable", Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        main {
            display: flex;
            max-width: 360px;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            text-align: center;
        }

        .logo {
            width: 64px;
            height: 64px;
            margin-bottom: 8px;
        }

        .logo svg {
            display: block;
            width: 100%;
            height: 100%;
        }

        h1 {
            margin: 0;
            font-size: 26px;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }

        p {
            margin: 0;
            color: var(--mute);
            font-size: 15px;
            line-height: 1.5;
        }

        button {
            margin-top: 10px;
            height: 44px;
            padding: 0 22px;
            border: 0;
            border-radius: 999px;
            background: var(--button);
            color: var(--on-button);
            font: inherit;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <main>
        <div class="logo" aria-hidden="true">{!! str_replace('<svg ', '<svg viewBox="0 0 50 50" ', file_get_contents(public_path('img/pixelfed-icon-color.svg'))) !!}</div>
        <h1>You’re offline</h1>
        <p>{{ $name }} can’t be reached right now. Check your connection and try again.</p>
        <button type="button" onclick="location.reload()">Try again</button>
    </main>
</body>
</html>
