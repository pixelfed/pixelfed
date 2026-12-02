@props(['title', 'message'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <meta property="og:site_name" content="{{ config_cache('app.name', 'Pixelfed') }}">
    <meta property="og:title" content="{{ $title }}">
    <link rel="shortcut icon" type="image/png" href="/img/favicon.png?v=2">
    <style>
        :root {
            --body-bg: #fff;
            --body-color: #6b7280;
            --heading: #111827;
            --border: rgba(0, 0, 0, .125);
            --link: #2c78bf;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --body-bg: #161618;
                --body-color: #9ca3af;
                --heading: #f3f4f6;
                --border: rgba(255, 255, 255, .12);
                --link: #60a5fa;
            }
        }

        .force-light-mode {
            --body-bg: #fff;
            --body-color: #6b7280;
            --heading: #111827;
            --border: rgba(0, 0, 0, .125);
            --link: #2c78bf;
        }

        .force-dark-mode {
            --body-bg: #161618;
            --body-color: #9ca3af;
            --heading: #f3f4f6;
            --border: rgba(255, 255, 255, .12);
            --link: #60a5fa;
        }

        *,
        ::before,
        ::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--body-bg);
            color: var(--body-color);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 14px;
            line-height: 1.6;
        }

        .embed-card {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 573px;
            height: 100vh;
            padding: 2rem;
            border: 1px solid var(--border);
            border-radius: 4px;
            text-align: center;
        }

        .embed-card img {
            display: block;
            margin: 0 auto;
        }

        .embed-card h1 {
            margin: 1rem 0 .5rem;
            color: var(--heading);
            font-size: 1.5rem;
            font-weight: 700;
        }

        .embed-card p {
            max-width: 22rem;
            margin: 0 auto 1.25rem;
            font-weight: 500;
        }

        .embed-card a {
            color: var(--link);
            font-weight: 700;
            text-decoration: none;
        }

        .embed-card a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="@if(request('ui-mode') === 'light') force-light-mode @elseif(request('ui-mode') === 'dark') force-dark-mode @endif">
    <div class="embed-card">
        <div>
            <img src="{{ config('app.logo') }}" width="40" height="40" alt="">
            <h1>{{ config_cache('app.name', 'Pixelfed') }}</h1>
            <p>{{ $message }}</p>
            <a href="{{ config('app.url') }}" target="_blank" rel="noopener">Visit {{ config_cache('app.name', 'Pixelfed') }}</a>
        </div>
    </div>
    <script>window.addEventListener("message",e=>{const t=e.data||{};window.parent&&"setHeight"===t.type&&window.parent.postMessage({type:"setHeight",id:t.id,height:document.getElementsByTagName("html")[0].scrollHeight},"*")});</script>
</body>
</html>
