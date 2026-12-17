@props([
    'name',
    'label',
    'value' => null,
    'error' => null,
    'hint' => null,
    'max' => null,
])

@php
    $id = $attributes->get('id', $name);
    $message = $error ?? $errors->first($name);
    $current = (string) ($value ?? old($name, ''));
@endphp

<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" class="text-small font-semibold text-mute">{{ $label }}</label>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($max) maxlength="{{ $max }}" data-counter="{{ $id }}-count" @endif
        @if ($message) aria-invalid="true" @endif
        aria-describedby="{{ $id }}-meta"
        {{ $attributes->except('id')->class([
            'block w-full resize-y rounded-xl border bg-transparent px-3.5 py-3 text-[15px] leading-[1.45] outline-none placeholder:text-mute focus-visible:border-ink',
            'border-like' => $message,
            'border-edge' => ! $message,
        ]) }}
    >{{ $current }}</textarea>
    <div id="{{ $id }}-meta" class="flex items-start justify-between gap-3 text-caption">
        @if ($message)
            <span class="text-like">{{ $message }}</span>
        @else
            <span class="text-mute">{{ $hint }}</span>
        @endif
        @if ($max)
            <span class="shrink-0 text-mute tabular-nums"><span id="{{ $id }}-count">{{ mb_strlen($current) }}</span> / {{ $max }}</span>
        @endif
    </div>
</div>
