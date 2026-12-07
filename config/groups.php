<?php

return [
    'enabled' => env('GROUPS_ENABLED', false),
    'federation' => env('GROUPS_FEDERATION', true),
    'federation_remote' => env('GROUPS_FEDERATION_REMOTE', true),

    'acl' => [
        'create_group' => [
            'admins' => env('GROUPS_ACL_CREATE_ADMINS', true),
            'users' => env('GROUPS_ACL_CREATE_USERS', true),
            'min_account_days' => env('GROUPS_ACL_CREATE_MIN_ACCOUNT_DAYS', 0),
        ],
    ],

    'limits' => [
        'create_max' => env('GROUPS_LIMIT_CREATE_MAX', 10),
        'member_max' => env('GROUPS_LIMIT_MEMBER_MAX', 0),
    ],

    'private' => [
        'software' => env('GROUPS_PRIVATE_SOFTWARE', 'lemmy:1.0,pixelfed,smithereen,bonfire'),
    ],

    'notifications' => [
        'busy' => [
            'minutes' => env('GROUPS_BUSY_MINUTES', 60),
            'comments' => env('GROUPS_BUSY_COMMENTS', 10),
            'likes' => env('GROUPS_BUSY_LIKES', 25),
            'thread' => env('GROUPS_BUSY_THREAD', 25),
            'per_thousand' => [
                'comments' => env('GROUPS_BUSY_COMMENTS_PER_THOUSAND', 2),
                'likes' => env('GROUPS_BUSY_LIKES_PER_THOUSAND', 5),
                'thread' => env('GROUPS_BUSY_THREAD_PER_THOUSAND', 4),
            ],
        ],
        'milestones' => [100, 500, 1000, 5000, 10000, 25000, 50000, 100000, 250000, 500000, 1000000],
        'busy_level' => env('GROUPS_BUSY_LEVEL', 'normal'),
        'milestones_enabled' => env('GROUPS_MILESTONES', true),
    ],

    'images' => [
        'storage' => env('GROUPS_IMAGES_STORAGE'),
        'avatars' => env('GROUPS_IMAGES_AVATARS', true),
        'photos' => env('GROUPS_IMAGES_PHOTOS', true),
        'links' => env('GROUPS_IMAGES_LINKS', false),
        'keep_days' => env('GROUPS_IMAGES_KEEP_DAYS', 90),
        'avatar_size' => 400,
        'header_width' => 1500,
        'photo_size' => 4096,
        'max_pixels' => 50000000,
    ],
];
