@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'error' => null,
    'hint' => null,
    'suffix' => null,
])

@php
    $id = $attributes->get('id', $name);
    $message = $error ?? $errors->first($name);
    $current = $value ?? ($type === 'password' ? null : old($name));
    $describedBy = $message ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp

<div class="flex flex-col gap-1.5">
    <div class="flex items-baseline justify-between gap-3">
        <label for="{{ $id }}" class="text-small font-semibold text-mute">{{ $label }}</label>
        {{ $aside ?? '' }}
    </div>
    @if ($suffix)
        <div @class([
            'flex h-12 w-full items-center overflow-hidden rounded-xl border focus-within:border-ink',
            'border-like' => $message,
            'border-edge' => ! $message,
        ])>
            <input
                id="{{ $id }}"
                name="{{ $name }}"
                type="{{ $type }}"
                @if (! is_null($current)) value="{{ $current }}" @endif
                @if ($message) aria-invalid="true" @endif
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->except('id')->class(['h-full min-w-0 flex-1 bg-transparent pl-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:outline-none']) }}
            >
            <span class="shrink-0 truncate pr-3.5 pl-1 text-[15px] text-mute">{{ $suffix }}</span>
        </div>
    @else
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if (! is_null($current)) value="{{ $current }}" @endif
            @if ($message) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('id')->class([
                'h-12 w-full rounded-xl border bg-transparent px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink',
                'border-like' => $message,
                'border-edge' => ! $message,
            ]) }}
        >
    @endif
    @if ($message)
        <p id="{{ $id }}-error" class="text-caption text-like">{{ $message }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-caption text-mute">{{ $hint }}</p>
    @endif
</div>
