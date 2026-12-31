@props(['followSystem' => false])
@php($css = \App\Services\BrandingService::css($followSystem))
@if ($css !== '')
    <style id="brand-css">{!! $css !!}</style>
@endif
