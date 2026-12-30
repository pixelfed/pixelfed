@props(['tone' => 'info'])

<div
    role="{{ $tone === 'error' ? 'alert' : 'status' }}"
    {{ $attributes->class([
        'mb-6 flex items-start gap-2.5 rounded-2xl px-4 py-3 text-small font-medium',
        'bg-like/10 text-like' => $tone === 'error',
        'bg-tile text-ink' => $tone !== 'error',
    ]) }}
>
    @if ($tone === 'error')
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mt-px size-[18px] shrink-0" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.25M12 16.25v.25"/></svg>
    @elseif ($tone === 'success')
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mt-px size-[18px] shrink-0" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.25 12.25 2.5 2.5 5-5.25"/></svg>
    @endif
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
