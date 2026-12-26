@props(['icon', 'label', 'value' => null, 'hint' => null, 'url' => null])
{{ $label }}{{ filled($value) ? ': '.$value : '' }}{{ $url ? ': '.$url : '' }}
@if (filled($hint))
{{ $hint }}
@endif
@if ($slot->isNotEmpty())
{{ $slot }}
@endif
