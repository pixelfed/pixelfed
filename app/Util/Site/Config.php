<?php

namespace App\Util\Site;

use App\Services\CircleService;
use App\Services\EmbedService;
use App\Services\GatedConversationService;
use App\Services\Klipy\KlipyService;
use App\Services\Media\AlbumVideos;
use App\Services\NewsroomService;
use App\Services\RemoteStarterKitService;
use App\Services\StarterKitService;
use App\Services\YearReview\YearReviewService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Config
{
    const CACHE_KEY = 'api:site:configuration:_v0.11';

    public static function get()
    {
        return Cache::remember(self::CACHE_KEY, 900, function () {
            $hls = [
                'enabled' => config('media.hls.enabled'),
            ];
            if (config('media.hls.enabled')) {
                $hls = [
                    'enabled' => true,
                    'debug' => (bool) config('media.hls.debug'),
                    'p2p' => (bool) config('media.hls.p2p'),
                    'p2p_debug' => (bool) config('media.hls.p2p_debug'),
                    'tracker' => config('media.hls.tracker'),
                    'ice' => config('media.hls.ice'),
                ];
            }

            return [
                'version' => config('pixelfed.version'),
                'open_registration' => (bool) config_cache('pixelfed.open_registration'),
                'show_legal_notice_link' => (bool) config_cache('instance.has_legal_notice'),
                'logo' => config('app.logo'),
                'uploader' => [
                    'max_photo_size' => (int) config_cache('pixelfed.max_photo_size'),
                    'max_caption_length' => (int) config_cache('pixelfed.max_caption_length'),
                    'max_altext_length' => (int) config_cache('pixelfed.max_altext_length'),
                    'album_limit' => (int) config_cache('pixelfed.max_album_length'),
                    'album_videos' => AlbumVideos::limit(),
                    'image_quality' => (int) config_cache('pixelfed.image_quality'),

                    'max_collection_length' => (int) config_cache('pixelfed.max_collection_length'),

                    'optimize_image' => (bool) config_cache('pixelfed.optimize_image'),
                    'optimize_video' => (bool) config_cache('pixelfed.optimize_video'),

                    'media_types' => config_cache('pixelfed.media_types'),
                    'mime_types' => config_cache('pixelfed.media_types') ? explode(',', config_cache('pixelfed.media_types')) : [],
                    'enforce_account_limit' => (bool) config_cache('pixelfed.enforce_account_limit'),
                ],

                'activitypub' => [
                    'enabled' => (bool) config_cache('federation.activitypub.enabled'),
                    'remote_follow' => config('federation.activitypub.remoteFollow'),
                ],

                'ab' => config('exp'),

                'site' => [
                    'name' => config_cache('app.name'),
                    'domain' => config('pixelfed.domain.app'),
                    'url' => config('app.url'),
                    'description' => config_cache('app.short_description'),
                ],

                'account' => [
                    'max_avatar_size' => config('pixelfed.max_avatar_size'),
                    'max_bio_length' => config('pixelfed.max_bio_length'),
                    'max_name_length' => config('pixelfed.max_name_length'),
                    'min_password_length' => config('pixelfed.min_password_length'),
                    'max_account_size' => config('pixelfed.max_account_size'),
                ],

                'username' => [
                    'remote' => [
                        'formats' => config('instance.username.remote.formats'),
                        'format' => config('instance.username.remote.format'),
                        'custom' => config('instance.username.remote.custom'),
                    ],
                ],

                'features' => [
                    'timelines' => [
                        'local' => true,
                        'network' => (bool) config('federation.network_timeline'),
                    ],
                    'mobile_apis' => (bool) config_cache('pixelfed.oauth_enabled'),
                    'mobile_registration' => (bool) config_cache('pixelfed.open_registration') && config('auth.in_app_registration'),
                    'stories' => (bool) config_cache('instance.stories.enabled'),
                    'video' => Str::contains(config_cache('pixelfed.media_types'), 'video/mp4'),
                    'import' => [
                        'instagram' => (bool) config_cache('pixelfed.import.instagram.enabled'),
                        'mastodon' => false,
                        'pixelfed' => false,
                    ],
                    'hls' => $hls,
                    'groups' => (bool) config_cache('groups.enabled'),
                    'starter_kits' => StarterKitService::enabled(),
                    'remote_starter_kits' => RemoteStarterKitService::enabled(),
                    'gifs' => KlipyService::enabled(),
                    'protected_comments' => GatedConversationService::enabled(),
                    'circles' => CircleService::enabled(),
                    'year_review' => YearReviewService::config(),
                    'embeds' => [
                        'post' => EmbedService::postsEnabled(),
                        'profile' => EmbedService::profilesEnabled(),
                    ],
                ],

                'announcements' => [
                    'style' => NewsroomService::bannerStyle(),
                ],
            ];
        });
    }

    public static function refresh()
    {
        Cache::forget(self::CACHE_KEY);

        return self::get();
    }

    public static function json()
    {
        return json_encode(self::get(), JSON_FORCE_OBJECT);
    }
}
