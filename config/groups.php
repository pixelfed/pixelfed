<?php

return [
    'enabled' => env('GROUPS_ENABLED', false),
    'federation' => env('GROUPS_FEDERATION', true),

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
];
