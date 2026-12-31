@props(['size' => 28, 'stacked' => false, 'bar' => false])
@php
    $wide = \App\Services\BrandingService::frontend()['images']['wide'];
    $reads = $wide ? $wide[$bar ? 'bar' : 'page'] : ['light' => false, 'dark' => false];
    $same = $reads['light'] === $reads['dark'];
@endphp
@if ($reads['light'] || $reads['dark'])
    <img src="{{ $wide['src'] }}" alt="{{ \App\Services\WebUiMeta::siteName() }}" width="{{ $wide['width'] }}" height="{{ $wide['height'] }}" @class(['w-auto max-w-[240px] object-contain', 'h-12' => $stacked, 'h-8 object-left' => ! $stacked, 'dark:hidden' => ! $same && $reads['light'], 'hidden dark:block' => ! $same && $reads['dark']])>
@endif
@unless ($same && $reads['light'])
    <span @class(['items-center', 'flex-col gap-3' => $stacked, 'gap-2.5' => ! $stacked, 'flex' => $same, 'hidden dark:flex' => ! $same && $reads['light'], 'flex dark:hidden' => ! $same && $reads['dark']])>
        <x-auth.mark :width="$size" :height="$size" :bar="$bar" />
        <span @class(['font-display text-title-sm' => $size > 28, 'max-[420px]:sr-only' => $size <= 28])>{{ \App\Services\WebUiMeta::siteName() }}</span>
    </span>
@endunless
