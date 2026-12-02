@props([
    'name' => 'password',
    'label',
    'error' => null,
    'hint' => null,
])

@php
    $id = $attributes->get('id', $name);
    $message = $error ?? $errors->first($name);
    $describedBy = $message ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp

<div class="flex flex-col gap-1.5">
    <div class="flex items-baseline justify-between gap-3">
        <label for="{{ $id }}" class="text-small font-semibold text-mute">{{ $label }}</label>
        {{ $aside ?? '' }}
    </div>
    <div class="relative">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="password"
            @if ($message) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('id')->class([
                'h-12 w-full rounded-xl border bg-transparent pr-12 pl-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink',
                'border-like' => $message,
                'border-edge' => ! $message,
            ]) }}
        >
        <button
            type="button"
            data-reveal
            aria-controls="{{ $id }}"
            aria-pressed="false"
            aria-label="{{ __('Press and hold to show password') }}"
            title="{{ __('Press and hold to show password') }}"
            class="group absolute inset-y-0 right-0 flex w-12 touch-none items-center justify-center rounded-r-xl text-mute hover:text-ink focus-visible:outline-offset-[-4px]"
        >
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-5 group-aria-pressed:hidden" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="hidden size-5 group-aria-pressed:block" aria-hidden="true"><path d="M3 3l18 18M10.6 5.6A9.7 9.7 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.9 3.6M6.6 6.7C4 8.4 2.5 12 2.5 12S6 18.5 12 18.5c1.7 0 3.2-.5 4.4-1.2M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
        </button>
    </div>
    @if ($message)
        <p id="{{ $id }}-error" class="text-caption text-like">{{ $message }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-caption text-mute">{{ $hint }}</p>
    @endif
</div>
