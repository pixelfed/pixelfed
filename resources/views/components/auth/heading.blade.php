@props(['title'])

<header {{ $attributes->class(['mb-7 flex flex-col gap-2']) }}>
    <h1 class="font-display text-title">{{ $title }}</h1>
    @if (trim($slot) !== '')
        <p class="text-[15px] leading-[1.45] text-mute">{{ $slot }}</p>
    @endif
</header>
