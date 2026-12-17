<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ $page['title'] }} · {{ config_cache('app.name') ?: 'Pixelfed' }}</title>
    <script>
        (function () {
            var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    @vite('resources/css/docs.css')
</head>
<body class="bg-bg text-ink antialiased">
    <main class="mx-auto w-full max-w-[680px] px-5 pt-[max(1.5rem,env(safe-area-inset-top))] pb-[max(2.5rem,env(safe-area-inset-bottom))]">
        <h1 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.035em] text-balance">{{ $page['title'] }}</h1>
        @if (! empty($page['custom']) && ! empty($page['updated_at']))
            <p class="mt-2 text-small text-mute">{{ __('Last updated :date', ['date' => \Illuminate\Support\Carbon::parse($page['updated_at'])->format('M j, Y')]) }}</p>
        @endif
        <div class="prose-doc mt-6">{!! $page['content'] !!}</div>
    </main>
</body>
</html>
