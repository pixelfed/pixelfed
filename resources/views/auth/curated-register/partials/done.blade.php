<div class="flex flex-col items-center text-center">
    <span class="mb-6 flex size-16 items-center justify-center rounded-full bg-tile text-ink" aria-hidden="true">
        <x-auth.icon :name="$icon ?? 'checkmark-circle-outline'" class="size-8" />
    </span>
    <x-auth.heading :title="$title" class="items-center">{{ $lead }}</x-auth.heading>
    @isset($body)
        <p class="-mt-3 text-small leading-[1.5] text-mute">{{ $body }}</p>
    @endisset
</div>
