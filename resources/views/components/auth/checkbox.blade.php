@props(['name', 'checked' => false])

<label class="flex cursor-pointer items-start gap-3 text-[15px] leading-[1.45]">
    <input
        type="checkbox"
        name="{{ $name }}"
        @checked($checked)
        {{ $attributes->class(['mt-0.5 size-[18px] shrink-0 cursor-pointer rounded accent-ink']) }}
    >
    <span>{{ $slot }}</span>
</label>
