@extends('layouts.docs')

@php
    $current = app()->getLocale();
    $manifest = collect(\App\Util\Localization\Localization::locales())->keyBy('code');
    $collator = new \Collator('en');
    $languages = collect(\App\Util\Localization\Localization::languages())
        ->map(fn ($code) => [
            'code' => $code,
            'name' => $manifest[$code]['name'] ?? locale_get_display_name($code, 'en'),
            'nativeName' => $manifest[$code]['nativeName'] ?? locale_get_display_name($code, $code),
        ])
        ->sort(fn ($a, $b) => $collator->compare($a['name'], $b['name']))
        ->values();
@endphp

@section('title', __('site.language'))
@section('eyebrow', config('pixelfed.domain.app'))
@section('lead', __('site.selectLocale'))
@section('description', __('site.selectLocale'))

@section('content')
<ul class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($languages as $language)
        @php($lang = $language['code'])
        @php($active = $current === $lang)
        <li>
            <a
                href="/i/lang/{{ $lang }}"
                lang="{{ $lang }}"
                @if ($active) aria-current="true" @endif
                @class([
                    'flex min-h-14 flex-col justify-center rounded-2xl px-4 py-2',
                    'bg-tile' => $active,
                    'hover:bg-tile' => ! $active,
                ])
            >
                <span @class(['text-[15px]', 'font-semibold' => $active]) lang="en">{{ $language['name'] }}</span>
                @if ($language['nativeName'] !== $language['name'])
                    <span class="text-small text-mute">{{ $language['nativeName'] }}</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>
@endsection
