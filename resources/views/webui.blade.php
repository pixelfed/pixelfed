<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Pixelfed') }}</title>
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
        })();
    </script>
    @vite('resources/js/main.ts')
</head>
<body>
    <div
        id="app"
        data-base="{{ $base ?? '/' }}"
        data-name="{{ config('app.name', 'Pixelfed') }}"
        data-domain="{{ config('pixelfed.domain.app') }}"
    ></div>
</body>
</html>
