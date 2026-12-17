<?php

return [
    'enabled' => env('PF_TRANSLATION', true),

    'source' => env('PF_TRANSLATION_SOURCE', 'server'),

    'records_url' => env('PF_TRANSLATION_RECORDS_URL', 'https://firefox.settings.services.mozilla.com/v1/buckets/main/collections'),

    'files_url' => env('PF_TRANSLATION_FILES_URL', 'https://firefox-settings-attachments.cdn.mozilla.net'),

    'catalog_ttl' => env('PF_TRANSLATION_CATALOG_TTL', 21600),

    'path' => env('PF_TRANSLATION_PATH', storage_path('app/translation-models')),
];
