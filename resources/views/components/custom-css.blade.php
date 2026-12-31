@if (config_cache('uikit.show_custom.css') && filled(config_cache('uikit.custom.css')))
    <style>{!! str_replace('</', '<\/', (string) config_cache('uikit.custom.css')) !!}</style>
@endif
