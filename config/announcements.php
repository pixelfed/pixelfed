<?php

return [
    'enabled' => (bool) env('PF_ANNOUNCEMENTS', true),

    'file' => env('PF_ANNOUNCEMENTS_FILE', resource_path('announcements/announcements.json')),

    'media' => 'img/announcements',
];
