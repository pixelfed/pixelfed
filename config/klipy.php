<?php

return [
    'enabled' => env('KLIPY_ENABLED', true),

    'api_key' => env('KLIPY_API_KEY'),

    'base_url' => env('KLIPY_BASE_URL', 'https://api.klipy.com/api/v1'),

    'locale' => env('KLIPY_LOCALE'),

    'timeout' => (float) env('KLIPY_TIMEOUT', 6),

    'searches_per_minute' => (int) env('KLIPY_SEARCHES_PER_MINUTE', 30),
];
