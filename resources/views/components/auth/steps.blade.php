@props(['current', 'steps'])

<ol class="mb-8 flex gap-2" aria-label="{{ __('Progress') }}">
    @foreach ($steps as $index => $label)
        @php($number = $index + 1)
        <li class="flex min-w-0 flex-1 flex-col gap-2" @if ($number === (int) $current) aria-current="step" @endif>
            <span @class(['h-1 rounded-full', 'bg-primary' => $number <= (int) $current, 'bg-line' => $number > (int) $current])></span>
            <span @class(['truncate text-micro font-semibold', 'text-ink' => $number === (int) $current, 'text-mute' => $number !== (int) $current])>
                <span class="sr-only">{{ __('Step :n:', ['n' => $number]) }}</span>{{ $label }}
            </span>
        </li>
    @endforeach
</ol>
