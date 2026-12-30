<?php

return [

    /*
    |--------------------------------------------------------------------------
    | ActivityPub
    |--------------------------------------------------------------------------
    |
    | ActivityPub configuration
    |
    */
    'activitypub' => [
        'enabled' => env('ACTIVITY_PUB', false),
        'outbox' => env('AP_OUTBOX', true),
        'inbox' => env('AP_INBOX', true),
        'sharedInbox' => env('AP_SHAREDINBOX', true),
        'max_payload_size' => env('AP_MAX_PAYLOAD_SIZE', 1048576),

        'remoteFollow' => env('AP_REMOTE_FOLLOW', true),

        'delivery' => [
            'timeout' => env('ACTIVITYPUB_DELIVERY_TIMEOUT', 30),
            'concurrency' => env('ACTIVITYPUB_DELIVERY_CONCURRENCY', 10),
            'queue' => env('ACTIVITYPUB_DELIVERY_QUEUE', 'deliver'),
            'chunk_size' => env('ACTIVITYPUB_DELIVERY_CHUNK_SIZE', 50),
            'logger' => [
                'enabled' => env('AP_LOGGER_ENABLED', false),
                'driver' => 'log',
            ],
            'failure_threshold' => env('AP_DELIVERY_FAILURE_THRESHOLD', 5),
            'max_backoff' => env('AP_DELIVERY_MAX_BACKOFF', 86400),
            'fail_after_days' => env('AP_DELIVERY_FAIL_AFTER_DAYS', 7),
        ],

        'ingest' => [
            'store_notes_without_followers' => env('AP_INGEST_STORE_NOTES_WITHOUT_FOLLOWERS', false),
        ],

        'authorized_fetch' => env('AUTHORIZED_FETCH', false),

        'island' => env('AP_ISLAND_MODE', false),

        'http_signatures' => [
            'format' => env('AP_HTTP_SIGNATURE_FORMAT', 'cavage'),
            'algorithm' => env('AP_HTTP_SIGNATURE_ALGORITHM', 'rsa-v1_5-sha256'),
            'fallback' => env('AP_HTTP_SIGNATURE_FALLBACK', true),
            'fallback_statuses' => env('AP_HTTP_SIGNATURE_FALLBACK_STATUSES', '400,401'),
            'remember_days' => env('AP_HTTP_SIGNATURE_REMEMBER_DAYS', 30),
            'learn_inbound' => env('AP_HTTP_SIGNATURE_LEARN_INBOUND', true),
            'accepted_algorithms' => env('AP_HTTP_SIGNATURE_ACCEPTED_ALGORITHMS', 'rsa-v1_5-sha256,rsa-pss-sha512,ecdsa-p256-sha256,ecdsa-p384-sha384,ed25519,ml-dsa-44,ml-dsa-65,ml-dsa-87'),
            'max_age' => env('AP_HTTP_SIGNATURE_MAX_AGE', 43200),
            'clock_skew' => env('AP_HTTP_SIGNATURE_CLOCK_SKEW', 3600),
            'generate_keys' => env('AP_HTTP_SIGNATURE_GENERATE_KEYS', true),
            'openssl_bin' => env('AP_HTTP_SIGNATURE_OPENSSL_BIN', 'openssl'),
        ],

        /*
         * FEP-8fcf: Followers collection synchronization across servers
         *
         * When enabled, followers-only posts are delivered with a signed
         * Collection-Synchronization header, the partial followers
         * collection is served to authenticated remote instances, and
         * incoming Collection-Synchronization headers are reconciled.
         */
        'followers_sync' => [
            'enabled' => env('AP_FOLLOWERS_SYNC', true),

            // Minimum seconds between two synchronizations of the same remote actor
            'cooldown' => env('AP_FOLLOWERS_SYNC_COOLDOWN', 900),

            // Maximum collection pages fetched from a remote server per synchronization
            'max_pages' => env('AP_FOLLOWERS_SYNC_MAX_PAGES', 10),
        ],

        'block_sync' => [
            'enabled' => env('AP_BLOCK_SYNC', true),
            'disclose' => env('AP_BLOCK_SYNC_DISCLOSE', true),
            'cooldown' => env('AP_BLOCK_SYNC_COOLDOWN', 900),
            'max_pages' => env('AP_BLOCK_SYNC_MAX_PAGES', 10),
            'reconcile_limit' => env('AP_BLOCK_SYNC_RECONCILE_LIMIT', 1000),
        ],

        'backfill' => [
            'enabled' => env('AP_BACKFILL_REPLIES', true),
            'cooldown' => env('AP_BACKFILL_REPLIES_COOLDOWN', 900),
            'video_cooldown' => env('AP_BACKFILL_VIDEO_COMMENTS_COOLDOWN', 120),
            'initial_wait' => env('AP_BACKFILL_REPLIES_INITIAL_WAIT', 300),
            'max_items' => env('AP_BACKFILL_REPLIES_MAX_ITEMS', 300),
            'max_pages' => env('AP_BACKFILL_REPLIES_MAX_PAGES', 30),
            'user_hourly' => env('AP_BACKFILL_REPLIES_USER_HOURLY', 60),
            'user_daily' => env('AP_BACKFILL_REPLIES_USER_DAILY', 300),
            'server_hourly' => env('AP_BACKFILL_REPLIES_SERVER_HOURLY', 600),
            'server_daily' => env('AP_BACKFILL_REPLIES_SERVER_DAILY', 3000),
        ],

        'profile_backfill' => [
            'enabled' => env('AP_BACKFILL_PROFILES', true),
            'cooldown' => env('AP_BACKFILL_PROFILES_COOLDOWN', 21600),
            'max_items' => env('AP_BACKFILL_PROFILES_MAX_ITEMS', 20),
            'max_pages' => env('AP_BACKFILL_PROFILES_MAX_PAGES', 4),
            'user_hourly' => env('AP_BACKFILL_PROFILES_USER_HOURLY', 5),
            'user_daily' => env('AP_BACKFILL_PROFILES_USER_DAILY', 25),
            'host_hourly' => env('AP_BACKFILL_PROFILES_HOST_HOURLY', 10),
            'host_daily' => env('AP_BACKFILL_PROFILES_HOST_DAILY', 100),
        ],
    ],

    'atom' => [
        'enabled' => env('ATOM_FEEDS', true),
    ],

    'avatars' => [
        'store_local' => env('REMOTE_AVATARS', true),
    ],

    'nodeinfo' => [
        'enabled' => env('NODEINFO', true),
    ],

    'webfinger' => [
        'enabled' => env('WEBFINGER', true),
    ],

    'activity_intents' => [
        'enabled' => env('ACTIVITY_INTENTS', true),
    ],

    'protected_comments' => [
        'enabled' => env('PF_PROTECTED_COMMENTS', true),
    ],

    'network_timeline' => env('PF_NETWORK_TIMELINE', true),
    'network_timeline_days_falloff' => env('PF_NETWORK_TIMELINE_DAYS_FALLOFF', 90),

    'custom_emoji' => [
        'enabled' => env('CUSTOM_EMOJI', false),

        // max size in bytes, default is 2mb
        'max_size' => env('CUSTOM_EMOJI_MAX_SIZE', 2000000),

        'limit' => (int) env('CUSTOM_EMOJI_LIMIT', 256000),
        'shrink' => (bool) env('CUSTOM_EMOJI_SHRINK', true),
        'shrink_remote' => (bool) env('CUSTOM_EMOJI_SHRINK_REMOTE', true),
        'shrink_size' => (int) env('CUSTOM_EMOJI_SHRINK_SIZE', 128),
        'webp_local' => (bool) env('CUSTOM_EMOJI_WEBP_LOCAL', false),
    ],

    'migration' => env('PF_ACCT_MIGRATION_ENABLED', true),

    'url_validation' => [

        /*
         * Skip resolution and domain ban checks for urls that belong to this
         * instance. Local urls are trusted by definition, and the app domain
         * often does not resolve to a globally routable address from inside
         * the app container (docker networks, split-horizon dns, CGNAT).
         * Failing those urls breaks local audience normalization and local
         * actor resolution on otherwise healthy instances.
         *
         * Scheme, userinfo, port and length checks still apply. Only the ban
         * list and address resolution are bypassed.
         */
        'skip_local_checks' => env('AP_SKIP_LOCAL_URL_CHECKS', true),

        /*
         * Accept urls whose host returned no A/AAAA records at all.
         *
         * Defaults to true. An empty answer is ambiguous (NXDOMAIN, SERVFAIL,
         * a container with no usable resolver, a libc whose res_* functions
         * PHP cannot use) and is far more often a local misconfiguration than
         * a hostile url. Failing closed there takes the whole instance off
         * the network.
         *
         * Hosts that positively resolve into non-global address space are
         * rejected regardless of this setting (unless the address is in
         * allowed_private_addresses below), and ip literals, single label
         * hosts and the loopback names are refused before resolution is ever
         * attempted.
         */
        'allow_unresolved' => env('AP_ALLOW_UNRESOLVED_HOSTS', true),

        /*
         * Non-global address ranges that federation is allowed to reach.
         * Comma separated ips or CIDR ranges, ipv4 and ipv6:
         *
         *   AP_ALLOWED_PRIVATE_ADDRESSES="192.168.1.0/24,10.8.0.5,fd00:1234::/48"
         */
        'allowed_private_addresses' => env('AP_ALLOWED_PRIVATE_ADDRESSES', ''),

    ],
];
