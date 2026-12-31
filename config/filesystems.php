<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('DANGEROUSLY_SET_FILESYSTEM_DRIVER', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Default Cloud Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Many applications store files both locally and in the cloud. For this
    | reason, you may specify a default "cloud" driver here. This driver
    | will be bound as the Cloud disk implementation in the container.
    |
    */

    'cloud' => env('FILESYSTEM_CLOUD', 's3'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3", "rackspace"
    |
    */

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'permissions' => [
                'file' => [
                    'public' => octdec((string) env('PF_FILESYSTEM_LOCAL_FILE_PUBLIC', '0644')),
                    'private' => octdec((string) env('PF_FILESYSTEM_LOCAL_FILE_PRIVATE', '0640')),
                ],
                'dir' => [
                    'public' => octdec((string) env('PF_FILESYSTEM_LOCAL_DIR_PUBLIC', '0755')),
                    'private' => octdec((string) env('PF_FILESYSTEM_LOCAL_DIR_PRIVATE', '0750')),
                ],
            ],
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'admin_settings' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'visibility' => env('AWS_VISIBILITY', 'public'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
            'options' => [
                'request_checksum_calculation' => env('AWS_REQUEST_CHECKSUM_CALCULATION', 'WHEN_SUPPORTED'),
                'response_checksum_validation' => env('AWS_RESPONSE_CHECKSUM_VALIDATION', 'WHEN_SUPPORTED'),
            ],
            'report' => false,
        ],

        'alt-primary' => [
            'enabled' => env('ALT_PRI_ENABLED', false),
            'driver' => 's3',
            'key' => env('ALT_PRI_AWS_ACCESS_KEY_ID'),
            'secret' => env('ALT_PRI_AWS_SECRET_ACCESS_KEY'),
            'region' => env('ALT_PRI_AWS_DEFAULT_REGION'),
            'bucket' => env('ALT_PRI_AWS_BUCKET'),
            'visibility' => 'public',
            'url' => env('ALT_PRI_AWS_URL'),
            'endpoint' => env('ALT_PRI_AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('ALT_PRI_AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
        ],

        'alt-secondary' => [
            'enabled' => env('ALT_SEC_ENABLED', false),
            'driver' => 's3',
            'key' => env('ALT_SEC_AWS_ACCESS_KEY_ID'),
            'secret' => env('ALT_SEC_AWS_SECRET_ACCESS_KEY'),
            'region' => env('ALT_SEC_AWS_DEFAULT_REGION'),
            'bucket' => env('ALT_SEC_AWS_BUCKET'),
            'visibility' => 'public',
            'url' => env('ALT_SEC_AWS_URL'),
            'endpoint' => env('ALT_SEC_AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('ALT_SEC_AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
        ],

        'spaces' => [
            'driver' => 's3',
            'admin_settings' => 'spaces',
            'key' => env('DO_SPACES_KEY'),
            'secret' => env('DO_SPACES_SECRET'),
            'endpoint' => env('DO_SPACES_ENDPOINT'),
            'region' => env('DO_SPACES_REGION'),
            'bucket' => env('DO_SPACES_BUCKET'),
            'visibility' => 'public',
            'options' => [
                'CacheControl' => 'max-age=31536000',
            ],
            'root' => env('DO_SPACES_ROOT', ''),
            'throw' => true,
            'url' => env('AWS_URL'),
        ],

        'backup' => [
            'driver' => env('PF_BACKUP_DRIVER', 's3'),
            'visibility' => 'private',
            'root' => env('PF_BACKUP_DRIVER', 'local') == 'local' ?
                storage_path('app/backups/') :
                env('PF_BACKUP_ROOT', '/'),
            'key' => env('PF_BACKUP_KEY'),
            'secret' => env('PF_BACKUP_SECRET'),
            'endpoint' => env('PF_BACKUP_ENDPOINT'),
            'region' => env('PF_BACKUP_REGION'),
            'bucket' => env('PF_BACKUP_BUCKET'),
        ],

    ],

];
