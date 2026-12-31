@php
    $siteName = config_cache('app.name') ?: 'Pixelfed';
    $locales = \App\Util\Localization\Localization::locales();
    $currentLocale = app()->getLocale();
    $themeColors = \App\Services\BrandingService::themeColors();
    $picture = auth()->guest() && ! View::hasSection('notice') ? \App\Services\BrandingService::cover('login') : null;
    $side = $picture && \App\Services\BrandingService::state()['login_layout'] === 'side';
    $behind = $picture && ! $side;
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
    <meta name="theme-color" content="{{ $themeColors['light'] }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $themeColors['dark'] }}" media="(prefers-color-scheme: dark)">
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
                    meta.setAttribute('content', dark ? '{{ $themeColors['dark'] }}' : '{{ $themeColors['light'] }}');
                    meta.removeAttribute('media');
                });
                document.querySelector('meta[name="color-scheme"]').setAttribute('content', theme);
            }
        })();
    </script>
    @vite(['resources/css/auth.css', 'resources/js/auth.ts'])
    <x-brand-css />
    <x-custom-css />
</head>
<body @class(['bg-bg', 'sm:bg-tile' => ! $picture])>
    @if ($behind)
        <img src="{{ $picture['src'] }}" srcset="{{ $picture['srcset'] }}" sizes="100vw" alt="" class="fixed inset-0 size-full object-cover">
    @endif
    <div @class(['relative', 'grid min-h-dvh lg:grid-cols-2' => $side])>
    @if ($side)
        <div class="h-56 p-3 pb-0 sm:h-72 lg:sticky lg:top-0 lg:h-dvh lg:p-4 lg:pr-0">
            <img src="{{ $picture['src'] }}" srcset="{{ $picture['srcset'] }}" sizes="(min-width: 1024px) 50vw, 100vw" alt="" class="size-full rounded-tile object-cover">
        </div>
    @endif
    <div @class(['flex flex-col items-center px-5 pt-[max(2.5rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))]', 'min-h-dvh' => ! $side])>
        <div @class(['flex w-full flex-1 flex-col items-center', 'sm:justify-center' => ! $behind, 'justify-center' => $behind])>
            @unless ($behind)
                <a href="/" class="mb-8 flex flex-col items-center gap-3 rounded-2xl text-ink">
                    <x-auth.brand :size="48" :stacked="true" />
                </a>
            @endunless

            <main @class([
                'w-full',
                'sm:rounded-tile sm:border sm:border-line sm:bg-surface sm:p-9' => ! $picture,
                'rounded-tile bg-surface p-6 sm:p-9' => $behind,
                'max-w-[560px]' => View::hasSection('notice'),
                'max-w-[460px]' => View::hasSection('wide') && ! View::hasSection('notice'),
                'max-w-[420px]' => ! View::hasSection('wide') && ! View::hasSection('notice'),
            ])>
                @if ($behind)
                    <a href="/" class="mb-6 flex w-fit items-center gap-2.5 rounded-2xl text-ink">
                        <x-auth.brand :size="34" />
                    </a>
                @endif
                @yield('content')
            </main>

            @hasSection('after')
                <div @class(['text-center text-[15px]', 'mt-6 w-full max-w-[420px] text-mute' => ! $behind, 'mt-4 max-w-full rounded-tile bg-surface px-6 py-3 text-ink-soft' => $behind])>
                    @yield('after')
                </div>
            @endif
        </div>

        <footer @class(['mt-10 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-small text-mute', 'rounded-tile bg-surface px-5 py-2.5' => $behind])>
            <a href="/site/about" class="hover:text-ink">{{ __('About') }}</a>
            <a href="{{ route('site.terms') }}" class="hover:text-ink">{{ __('Terms') }}</a>
            <a href="{{ route('site.privacy') }}" class="hover:text-ink">{{ __('Privacy') }}</a>
            <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">{{ __('Powered by Pixelfed') }}</a>
            @if (count($locales) > 1)
                <label class="relative inline-flex items-center gap-1.5 hover:text-ink">
                    <span class="sr-only">{{ __('Language') }}</span>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.75 5.6 3.75 9S14.5 18.4 12 21c-2.5-2.6-3.75-5.6-3.75-9S9.5 5.6 12 3Z"/></svg>
                    <select data-locale class="field-sizing-content cursor-pointer appearance-none bg-transparent pr-1 text-small outline-none">
                        @foreach ($locales as $locale)
                            <option value="{{ $locale['code'] }}" @selected($locale['code'] === $currentLocale)>{{ ! empty($locale['nativeName']) && $locale['nativeName'] !== $locale['name'] ? $locale['name'].' · '.$locale['nativeName'] : $locale['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><a href="{{ route('site.language') }}" class="hover:text-ink">{{ __('Language') }}</a></noscript>
            @endif
        </footer>
    </div>
    </div>
</body>
</html>
