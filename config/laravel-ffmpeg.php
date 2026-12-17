<?php

return [
    'ffmpeg' => [
        'binaries' => env('FFMPEG_BINARIES', 'ffmpeg'),
        'threads' => env('FFMPEG_THREADS', false),
    ],

    'ffprobe' => [
        'binaries' => env('FFPROBE_BINARIES', 'ffprobe'),
    ],

    // ffmpeg and ffprobe must report the same release as 9.0+
    'verify_version' => env('FFMPEG_VERIFY_VERSION', true),

    'restrict_options' => true,

    'timeout' => 3600,

    'idle_timeout' => null,

    'queue' => [
        'connection' => null,
        'queue' => null,
        'tries' => 1,
        'backoff' => 0,
        'timeout' => null,
    ],

    'enable_events' => env('FFMPEG_ENABLE_EVENTS', true),

    'redact_credentials' => env('FFMPEG_REDACT_CREDENTIALS', false),

    'temporary_files_root' => env('FFMPEG_TEMPORARY_FILES_ROOT', sys_get_temp_dir()),

    'min_hls_version' => env('FFMPEG_MIN_HLS_VERSION', '9.0.0'),
];
