@props([
    'variant' => 'primary',
    'href' => null,
    'type' => 'submit',
])

@php
    $classes = [
        'group inline-flex h-[52px] w-full items-center justify-center gap-2 rounded-full px-6 text-[16px] font-semibold transition-opacity disabled:opacity-40 aria-busy:opacity-60',
        'bg-primary text-on-primary' => $variant === 'primary',
        'border-[1.5px] border-ink text-ink' => $variant === 'secondary',
        'bg-tile text-ink' => $variant === 'quiet',
        'bg-like text-white' => $variant === 'danger',
        'bg-[#6364ff] text-white' => $variant === 'mastodon',
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" class="hidden size-5 animate-spin group-aria-busy:block" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <span class="inline-flex items-center gap-2 group-aria-busy:hidden">{{ $slot }}</span>
    </button>
@endif
