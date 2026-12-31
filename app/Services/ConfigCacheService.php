<?php

namespace App\Services;

use App\Models\ConfigCache as ConfigCacheModel;
use Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class ConfigCacheService
{
    const CACHE_KEY = 'config_cache:_v0-key:';

    const PROTECTED_KEYS = [
        'filesystems.disks.s3.key',
        'filesystems.disks.s3.secret',
        'filesystems.disks.spaces.key',
        'filesystems.disks.spaces.secret',
        'captcha.hcaptcha.secret',
        'captcha.turnstile.secret',
        'captcha.cap.secret',
        'klipy.api_key',
    ];

    public const RUNTIME_KEYS = [
        'instance.email',
        'pixelfed.min_registration_age',
    ];

    public static function applyRuntime(): void
    {
        if (! config('instance.enable_cc')) {
            return;
        }

        foreach (self::RUNTIME_KEYS as $key) {
            try {
                $value = self::get($key);
            } catch (\Throwable) {
                continue;
            }

            if ($value !== null && $value !== false && $value !== '') {
                config([$key => $value]);
            }
        }
    }

    public static function get($key)
    {
        $cacheKey = self::CACHE_KEY.$key;
        $ttl = now()->addHours(12);
        if (! config('instance.enable_cc')) {
            return config($key);
        }

        $protect = in_array($key, self::PROTECTED_KEYS);

        try {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                if ($protect) {
                    try {
                        return decrypt($cached);
                    } catch (DecryptException) {
                        Cache::forget($cacheKey);
                    }
                } else {
                    return $cached;
                }
            }

            $stored = (function () use ($key) {
                $allowed = [
                    'app.name',
                    'instance.email',
                    'pixelfed.min_registration_age',
                    'app.short_description',
                    'app.description',
                    'app.rules',

                    'pixelfed.max_photo_size',
                    'pixelfed.max_album_length',
                    'pixelfed.max_album_videos',
                    'pixelfed.image_quality',
                    'pixelfed.media_types',

                    'pixelfed.open_registration',
                    'federation.activitypub.enabled',
                    'instance.stories.enabled',
                    'instance.stories.max_per_day',
                    'instance.stories.max_video_seconds',
                    'instance.stories.federation',
                    'instance.stories.replies',
                    'instance.announcements.style',
                    'groups.enabled',
                    'groups.federation',
                    'groups.acl.create_group.admins',
                    'groups.acl.create_group.users',
                    'groups.acl.create_group.min_account_days',
                    'groups.limits.create_max',
                    'groups.limits.member_max',
                    'groups.federation_remote',
                    'groups.private.software',
                    'groups.notifications.busy_level',
                    'groups.notifications.milestones_enabled',
                    'groups.images.storage',
                    'groups.images.avatars',
                    'groups.images.photos',
                    'groups.images.links',
                    'groups.images.keep_days',
                    'pixelfed.starter_kits.enabled',
                    'pixelfed.starter_kits.create_mode',
                    'pixelfed.starter_kits.max_items',
                    'pixelfed.starter_kits.max_per_account',
                    'pixelfed.starter_kits.picks',
                    'pixelfed.starter_kits.remote',
                    'pixelfed.starter_kits.blocked_domains',
                    'pixelfed.year_review.enabled',
                    'pixelfed.alt_text.federate',
                    'pixelfed.oauth_enabled',
                    'pixelfed.import.instagram.enabled',
                    'pixelfed.bouncer.enabled',
                    'federation.activitypub.authorized_fetch',
                    'federation.activitypub.island',
                    'instance.restricted.enabled',
                    'instance.emails.digest.enabled',
                    'instance.emails.inactive.enabled',
                    'instance.emails.daily_limit',
                    'federation.activitypub.backfill.enabled',
                    'federation.activitypub.profile_backfill.enabled',
                    'translation.enabled',
                    'translation.source',
                    'federation.activitypub.delivery.failure_threshold',
                    'federation.activitypub.delivery.max_backoff',
                    'federation.activitypub.delivery.fail_after_days',
                    'instance.oauth.open_apps',
                    'instance.oauth.review_apps',

                    'pixelfed.enforce_email_verification',
                    'pixelfed.max_account_size',
                    'pixelfed.enforce_account_limit',

                    'uikit.custom.css',
                    'uikit.custom.js',
                    'uikit.show_custom.css',
                    'uikit.show_custom.js',
                    'about.title',

                    'pixelfed.cloud_storage',

                    'account.autofollow',
                    'account.autofollow_usernames',
                    'config.discover.features',
                    'instance.discover.public',
                    'pixelfed.discover.remote',
                    'pixelfed.discover.window_days',
                    'pixelfed.discover.personalize',

                    'instance.has_legal_notice',

                    'pixelfed.directory',
                    'app.banner_image',
                    'pixelfed.directory.submission-key',
                    'pixelfed.directory.submission-ts',
                    'pixelfed.directory.has_submitted',
                    'pixelfed.directory.latest_response',
                    'pixelfed.directory.is_synced',
                    'pixelfed.directory.testimonials',

                    'instance.static_header.default',
                    'instance.static_header.locked',
                    'instance.landing.show_directory',
                    'instance.landing.show_explore',
                    'instance.landing.popular_min_likes',
                    'instance.landing.featured_creators',
                    'instance.landing.layout',
                    'instance.landing.layouts',
                    'instance.admin.pid',
                    'instance.banner.blurhash',

                    'autospam.nlp.enabled',

                    'instance.curated_registration.enabled',

                    'federation.migration',

                    'pixelfed.max_caption_length',
                    'pixelfed.max_bio_length',
                    'pixelfed.max_name_length',
                    'pixelfed.min_password_length',
                    'pixelfed.max_avatar_size',
                    'pixelfed.max_altext_length',
                    'pixelfed.allow_app_registration',
                    'pixelfed.app_registration_rate_limit_attempts',
                    'pixelfed.app_registration_rate_limit_decay',
                    'pixelfed.app_registration_confirm_rate_limit_attempts',
                    'pixelfed.app_registration_confirm_rate_limit_decay',
                    'instance.embed.profile',
                    'instance.embed.post',

                    'captcha.enabled',
                    'captcha.driver',
                    'captcha.hcaptcha.secret',
                    'captcha.hcaptcha.sitekey',
                    'captcha.turnstile.secret',
                    'captcha.turnstile.sitekey',
                    'captcha.cap.endpoint',
                    'captcha.cap.sitekey',
                    'captcha.cap.secret',
                    'captcha.active.login',
                    'captcha.active.register',
                    'captcha.active.forgot_password',
                    'captcha.active.password_reset',
                    'captcha.active.forgot_email',
                    'captcha.active.curated_register',
                    'federation.custom_emoji.enabled',
                    'federation.custom_emoji.limit',
                    'federation.custom_emoji.shrink',
                    'federation.custom_emoji.shrink_remote',
                    'federation.custom_emoji.shrink_size',
                    'federation.custom_emoji.webp_local',

                    'pixelfed.optimize_image',
                    'pixelfed.optimize_video',
                    'media.camera_details',
                    'klipy.enabled',
                    'klipy.api_key',
                    'pixelfed.max_collection_length',
                    'media.delete_local_after_cloud',
                    'instance.user_filters.max_user_blocks',
                    'instance.user_filters.max_user_mutes',
                    'instance.user_filters.max_domain_blocks',

                    'filesystems.cloud_source',
                    'filesystems.disks.s3.key',
                    'filesystems.disks.s3.secret',
                    'filesystems.disks.s3.region',
                    'filesystems.disks.s3.bucket',
                    'filesystems.disks.s3.visibility',
                    'filesystems.disks.s3.url',
                    'filesystems.disks.s3.endpoint',
                    'filesystems.disks.s3.use_path_style_endpoint',

                    'filesystems.disks.spaces.key',
                    'filesystems.disks.spaces.secret',
                    'filesystems.disks.spaces.region',
                    'filesystems.disks.spaces.bucket',
                    'filesystems.disks.spaces.visibility',
                    'filesystems.disks.spaces.url',
                    'filesystems.disks.spaces.endpoint',
                    'filesystems.disks.spaces.use_path_style_endpoint',

                    'instance.stats.total_local_posts',
                    // 'system.user_mode'
                ];

                if (! in_array($key, $allowed)) {
                    return false;
                }

                $protect = in_array($key, self::PROTECTED_KEYS);

                $v = config($key);
                $c = ConfigCacheModel::where('k', $key)->first();

                if ($c) {
                    return $c->v ?? ($v === null ? false : ($protect ? encrypt($v) : $v));
                }

                if ($v === null) {
                    return false;
                }

                $stored = $protect ? encrypt($v) : $v;

                $cc = new ConfigCacheModel;
                $cc->k = $key;
                $cc->v = $stored;
                $cc->save();

                return $stored;
            })();

            if ($stored === false) {
                return config($key);
            }

            Cache::put($cacheKey, $stored, $ttl);

            return $protect ? decrypt($stored) : $stored;
        } catch (Exception|QueryException) {
            return config($key);
        }
    }

    public static function put($key, $val)
    {
        $exists = ConfigCacheModel::whereK($key)->first();

        $protect = in_array($key, self::PROTECTED_KEYS);
        $stored = $protect ? encrypt($val) : $val;

        if ($exists) {
            $exists->v = $stored;
            $exists->save();
            self::stored($key, $stored);

            return self::get($key);
        }

        $cc = new ConfigCacheModel;
        $cc->k = $key;
        $cc->v = $stored;
        $cc->save();

        self::stored($key, $stored);

        return self::get($key);
    }

    private static function stored(string $key, mixed $stored): void
    {
        Cache::put(self::CACHE_KEY.$key, $stored, now()->addHours(12));

        if (str_starts_with($key, 'filesystems.')) {
            CloudDiskService::forget();
        }
    }
}
