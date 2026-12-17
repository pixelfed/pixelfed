<ol class="flex flex-col divide-y divide-line rounded-2xl border border-line">
    @foreach ($rules as $index => $rule)
        <li class="flex items-start gap-3 px-4 py-3.5">
            <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-tile text-small font-semibold tabular-nums">{{ $index + 1 }}</span>
            <p class="min-w-0 flex-1 pt-0.5 text-[15px] leading-[1.45] break-words">{{ $rule }}</p>
        </li>
    @endforeach
</ol>
