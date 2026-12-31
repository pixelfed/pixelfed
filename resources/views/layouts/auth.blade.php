@php
    $siteName = config_cache('app.name') ?: 'Pixelfed';
    $locales = \App\Util\Localization\Localization::locales();
    $currentLocale = app()->getLocale();
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', $currentLocale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ View::hasSection('title') ? trim(View::yieldContent('title')).' · ' : '' }}{{ $siteName }}</title>
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0b0c" media="(prefers-color-scheme: dark)">
    <x-app-icons :manifest="true" />
    <script>
        (function () {
            var theme = null;
            try {
                theme = localStorage.getItem('pf:theme');
            } catch (e) {}
            var dark = theme === 'dark' || (theme !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            if (theme === 'light' || theme === 'dark') {
                document.querySelectorAll('meta[name="theme-color"]').forEach(function (meta) {
                    meta.setAttribute('content', dark ? '#0b0b0c' : '#ffffff');
                    meta.removeAttribute('media');
                });
                document.querySelector('meta[name="color-scheme"]').setAttribute('content', theme);
            }
        })();
    </script>
    @vite(['resources/css/auth.css', 'resources/js/auth.ts'])
    <x-custom-css />
</head>
<body class="bg-bg sm:bg-tile">
    <div class="flex min-h-dvh flex-col items-center px-5 pt-[max(2.5rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))]">
        <div class="flex w-full flex-1 flex-col items-center sm:justify-center">
            <a href="/" class="mb-8 flex flex-col items-center gap-3 rounded-2xl text-ink">
                <x-auth.mark class="size-12" width="48" height="48" />
                <span class="font-display text-title-sm">{{ $siteName }}</span>
            </a>

            <main @class([
                'w-full sm:rounded-tile sm:border sm:border-line sm:bg-surface sm:p-9',
                'max-w-[560px]' => View::hasSection('notice'),
                'max-w-[460px]' => View::hasSection('wide') && ! View::hasSection('notice'),
                'max-w-[420px]' => ! View::hasSection('wide') && ! View::hasSection('notice'),
            ])>
                @yield('content')
            </main>

            @hasSection('after')
                <div class="mt-6 w-full max-w-[420px] text-center text-[15px] text-mute">
                    @yield('after')
                </div>
            @endif
        </div>

        <footer class="mt-10 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-small text-mute">
            <a href="/site/about" class="hover:text-ink">{{ __('About') }}</a>
            <a href="{{ route('site.terms') }}" class="hover:text-ink">{{ __('Terms') }}</a>
            <a href="{{ route('site.privacy') }}" class="hover:text-ink">{{ __('Privacy') }}</a>
            <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">{{ __('Powered by Pixelfed') }}</a>
            @if (count($locales) > 1)
                <label class="relative inline-flex items-center gap-1.5 hover:text-ink">
                    <span class="sr-only">{{ __('Language') }}</span>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.75 5.6 3.75 9S14.5 18.4 12 21c-2.5-2.6-3.75-5.6-3.75-9S9.5 5.6 12 3Z"/></svg>
                    <select data-locale class="cursor-pointer appearance-none bg-transparent pr-1 text-small outline-none">
                        @foreach ($locales as $locale)
                            <option value="{{ $locale['code'] }}" @selected($locale['code'] === $currentLocale)>{{ ! empty($locale['nativeName']) && $locale['nativeName'] !== $locale['name'] ? $locale['name'].' · '.$locale['nativeName'] : $locale['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><a href="{{ route('site.language') }}" class="hover:text-ink">{{ __('Language') }}</a></noscript>
            @endif
        </footer>
    </div>
</body>
</html>
