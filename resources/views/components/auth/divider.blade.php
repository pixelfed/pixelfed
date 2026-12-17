<div {{ $attributes->class(['my-6 flex items-center gap-3 text-caption text-mute']) }} role="separator">
    <span class="h-px flex-1 bg-line"></span>
    @if (trim($slot) !== '')
        <span>{{ $slot }}</span>
        <span class="h-px flex-1 bg-line"></span>
    @endif
</div>
