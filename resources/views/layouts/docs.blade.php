@php
    $siteName = config_cache('app.name') ?: 'Pixelfed';
    $pageTitle = html_entity_decode(trim(View::yieldContent('title')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $description = html_entity_decode(trim(View::yieldContent('description')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $openRegistration = (bool) config_cache('pixelfed.open_registration');
    $here = request()->getRequestUri();
    $loginHref = '/login?next='.urlencode($here);
    $pill = 'inline-flex h-11 items-center justify-center rounded-full px-[18px] text-[15px] font-semibold';
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle !== '' ? $pageTitle.' · ' : '' }}{{ $siteName }}</title>
@if ($description !== '')
    <meta name="description" content="{{ $description }}">
    <meta property="og:description" content="{{ $description }}">
@endif
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $pageTitle !== '' ? $pageTitle : $siteName }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ request()->url() }}">
    <link rel="canonical" href="{{ request()->url() }}">
@hasSection('robots')
    <meta name="robots" content="@yield('robots')">
@endif
    <link rel="icon" type="image/png" href="/img/favicon.png?v=2">
    <link rel="apple-touch-icon" type="image/png" href="/img/favicon.png?v=2">
    <script>
        (function () {
            var theme = null;
            try {
                theme = localStorage.getItem('pf:theme');
            } catch (e) {}
            var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    @vite('resources/css/docs.css')
</head>
<body class="bg-bg text-ink antialiased">
    <a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-10 focus:rounded-full focus:bg-ink focus:px-4 focus:py-2 focus:text-bg">{{ __('Skip to content') }}</a>

    <header class="border-b border-line">
        <div class="mx-auto flex min-h-[72px] w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-6">
            <a href="/" class="flex min-h-11 items-center gap-2.5 font-display text-[21px] font-bold tracking-[-0.03em]">
                <x-auth.mark class="size-7" width="28" height="28" />
                <span class="max-[420px]:sr-only">{{ $siteName }}</span>
            </a>
            <nav aria-label="{{ __('Account') }}" class="flex items-center gap-2">
                @auth
                    <a href="/" class="{{ $pill }} bg-ink text-bg">{{ __('Open :app', ['app' => $siteName]) }}</a>
                @else
                    <a href="{{ $loginHref }}" class="{{ $pill }} border-[1.5px] border-ink">{{ __('Log in') }}</a>
                    @if ($openRegistration)
                        <a href="/register" class="{{ $pill }} bg-ink text-bg">{{ __('Create account') }}</a>
                    @endif
                @endauth
            </nav>
        </div>
    </header>

    <div class="mx-auto w-full max-w-[75rem] px-6 pt-8 pb-20 lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-16 lg:pt-12">
        @unless (View::hasSection('bare'))
            <details class="mb-8 rounded-2xl border border-line lg:hidden">
                <summary class="flex h-12 cursor-pointer list-none items-center justify-between px-4 font-semibold [&::-webkit-details-marker]:hidden">
                    {{ __('Browse topics') }}
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="border-t border-line p-2">
                    <x-docs.nav />
                </div>
            </details>

            <aside class="hidden lg:block">
                <div class="sticky top-8">
                    <x-docs.nav />
                </div>
            </aside>
        @endunless

        <main id="content" @class(['min-w-0 max-w-[720px]', 'lg:col-span-2 lg:mx-auto lg:w-full' => View::hasSection('bare')])>
            @hasSection('eyebrow')
                <p class="mb-3 text-small font-semibold text-mute">@yield('eyebrow')</p>
            @endif
            <h1 class="font-display text-[34px] leading-[1.08] font-bold tracking-[-0.035em] text-balance wrap-anywhere sm:text-[40px]">@yield('heading', $pageTitle)</h1>
            @hasSection('lead')
                <p class="mt-3 text-body-lg text-pretty text-mute">@yield('lead')</p>
            @endif

            @if (session('status'))
                <p role="status" class="mt-6 rounded-2xl bg-tile px-4 py-3 text-[15px] font-semibold">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p role="alert" class="mt-6 rounded-2xl bg-like/10 px-4 py-3 text-[15px] font-semibold text-like">{{ session('error') }}</p>
            @endif

            <div class="mt-8">
                @yield('content')
            </div>
        </main>
    </div>

    <footer class="border-t border-line">
        <div class="mx-auto flex w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 py-8 text-small text-mute">
            <span>{{ config('pixelfed.domain.app') }}</span>
            <nav aria-label="{{ __('Footer') }}" class="flex flex-wrap gap-x-5 gap-y-2">
                <a href="/site/about" class="hover:text-ink">{{ __('About') }}</a>
                <a href="/site/help" class="hover:text-ink">{{ __('Help') }}</a>
                <a href="/site/terms" class="hover:text-ink">{{ __('Terms') }}</a>
                <a href="/site/privacy" class="hover:text-ink">{{ __('Privacy') }}</a>
                <a href="/site/language" class="hover:text-ink">{{ __('Language') }}</a>
                <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">{{ __('Powered by Pixelfed') }}</a>
            </nav>
        </div>
    </footer>
</body>
</html>
