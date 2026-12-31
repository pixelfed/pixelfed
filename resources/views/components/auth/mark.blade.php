@props(['width' => 48, 'height' => 48, 'bar' => false])
@php
    $brand = \App\Services\BrandingService::frontend();
    $solid = $bar && $brand['images']['logo_dark'] ? $brand['bar'] : null;
    $pictures = $solid && $solid['light'] === $solid['dark']
        ? [$solid['light'] ? 'logo_dark' : 'logo' => '']
        : ['logo' => $brand['images']['logo_dark'] ? 'dark:hidden' : '', 'logo_dark' => 'hidden dark:block'];
    $style = "width: {$width}px; height: {$height}px";
@endphp
@if ($brand['images']['logo'])
    @foreach ($pictures as $slot => $show)
        @if ($picture = $brand['images'][$slot])
            <img src="{{ $picture['src'] }}" srcset="{{ $picture['srcset'] }}" alt="" width="{{ $width }}" height="{{ $height }}" style="{{ $style }}{{ $picture['round'] ? '; border-radius: 22%' : '' }}" {{ $attributes->class(['shrink-0 object-contain', $show]) }}>
        @endif
    @endforeach
@elseif ($brand['logo'] === 'color')
    <img src="/img/pixelfed-icon-color.svg" alt="" width="{{ $width }}" height="{{ $height }}" style="{{ $style }}" {{ $attributes->class('shrink-0') }}>
@elseif ($brand['logo'] === 'letter')
    <svg viewBox="0 0 50 50" aria-hidden="true" width="{{ $width }}" height="{{ $height }}" style="{{ $style }}" {{ $attributes->class('shrink-0') }}><circle cx="25" cy="25" r="25" fill="var(--color-primary, var(--button))"/><text x="25" y="35" text-anchor="middle" font-size="28" font-weight="700" fill="var(--color-on-primary, var(--on-button))">{{ $brand['letter'] }}</text></svg>
@elseif ($brand['logo'] !== 'none')
    <svg viewBox="0 0 50 50" fill="{{ $brand['logo'] === 'tint' ? 'var(--color-primary)' : 'currentColor' }}" aria-hidden="true" width="{{ $width }}" height="{{ $height }}" style="{{ $style }}" {{ $attributes->class('shrink-0') }}><path fill-rule="evenodd" d="M25 50C11.193 50 0 38.807 0 25S11.193 0 25 0s25 11.193 25 25-11.193 25-25 25zm-1.985-19.542h4.586c4.32 0 7.823-3.41 7.823-7.615 0-4.206-3.502-7.616-7.823-7.616h-6.619c-2.492 0-4.513 1.967-4.513 4.394v17.1l6.546-6.263z"/></svg>
@endif
