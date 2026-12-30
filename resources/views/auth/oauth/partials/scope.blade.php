<li class="flex items-center gap-3 px-4 py-3">
    <span @class([
        'flex size-9 shrink-0 items-center justify-center rounded-xl',
        'bg-like/10 text-like' => $level === 'danger',
        'bg-[#fff4d6] text-[#8a5a00] dark:bg-[#3a2e10] dark:text-[#ffcf66]' => $level === 'warning',
        'bg-tile text-ink-soft' => $level === 'default',
    ])>
        <x-auth.icon :name="$icon" class="size-[18px]" />
    </span>
    <span class="min-w-0 flex-1">
        <span class="block text-[15px] leading-[1.3]">{{ $scope->description }}</span>
        <span class="mt-0.5 block font-mono text-caption text-dim">{{ $scope->id }}</span>
    </span>
</li>
