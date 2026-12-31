<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\AdminOverviewService;
use App\Services\BrandingService;
use App\Services\CloudDiskService;
use App\Services\ConfigCacheService;
use App\Services\Email\EmailPreferenceService;
use App\Services\Federation\FederationPolicy;
use App\Services\FilesystemService;
use App\Services\Internal\BeagleService;
use App\Services\LandingContentService;
use App\Services\LandingLayoutService;
use App\Services\Media\AlbumVideos;
use App\Services\Media\AltTextService;
use App\Services\Media\CameraDetails;
use App\Services\PublicContentService;
use App\Services\ServerBannerService;
use App\Services\Translation\TranslationModelService;
use App\Services\YearReview\YearReviewService;
use App\Util\Site\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SettingsController extends AdminApiController
{
    private const BRANDING = ['logo', 'color', 'level', 'login_layout'];

    public const MEDIA_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/heic', 'video/mp4', 'video/mov'];

    public const CAPTCHA_DRIVERS = ['hcaptcha', 'turnstile', 'cap'];

    public const CAPTCHA_PLACES = ['login', 'register', 'forgot_password', 'password_reset', 'forgot_email', 'curated_register'];

    public const MAX_RULES = 30;

    public const MAX_AUTOFOLLOW = 5;

    private const CACHES = [
        'api:v1:instance-data:rules',
        'api:v1:instance-data-response-v1',
        'api:v2:instance-data-response-v2',
        'api:v1:instance-data:contact',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        return $this->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $data = $request->validate(array_merge(BrandingController::rules(), [
            'general' => 'sometimes|array',
            'general.name' => 'sometimes|string|min:1|max:50',
            'general.short_description' => 'sometimes|nullable|string|max:500',
            'general.description' => 'sometimes|nullable|string|max:10000',
            'general.contact_email' => 'sometimes|nullable|email:rfc|max:120',
            'general.admin' => ['sometimes', 'nullable', 'string', Rule::in(array_column($this->admins(), 'profile_id'))],
            'general.show_directory' => 'sometimes|boolean',
            'general.restricted' => 'sometimes|boolean',
            'general.rules' => 'sometimes|array|max:'.self::MAX_RULES,
            'general.rules.*' => 'string|min:5|max:1000',

            'appearance' => 'sometimes|array',
            'appearance.static_header' => 'sometimes|boolean',
            'appearance.static_header_locked' => 'sometimes|boolean',
            'landing' => 'sometimes|array',
            'landing.layout' => 'sometimes|string|in:'.implode(',', array_keys(LandingLayoutService::SECTIONS)),
            'landing.min_likes' => 'sometimes|integer|min:0|max:'.LandingContentService::MAX_MIN_LIKES,
            'landing.creators' => 'sometimes|array|max:'.LandingContentService::MAX_CREATORS,
            'landing.creators.*' => 'distinct|string|regex:/^\d{1,20}$/',

            'registration' => 'sometimes|array',
            'registration.mode' => 'sometimes|in:open,approval,closed',
            'registration.email_verification' => 'sometimes|boolean',
            'registration.min_age' => 'sometimes|integer|min:13|max:99',
            'registration.app_signup' => 'sometimes|boolean',
            'registration.app_signup_attempts' => 'sometimes|integer|min:1|max:1000',
            'registration.app_signup_decay' => 'sometimes|integer|min:60|max:604800',
            'registration.app_confirm_attempts' => 'sometimes|integer|min:1|max:1000',
            'registration.app_confirm_decay' => 'sometimes|integer|min:60|max:604800',
            'registration.captcha' => 'sometimes|array',
            'registration.captcha.enabled' => 'required_with:registration.captcha|boolean',
            'registration.captcha.driver' => ['required_with:registration.captcha', Rule::in(self::CAPTCHA_DRIVERS)],
            'registration.captcha.places' => 'required_with:registration.captcha|array',
            'registration.captcha.places.*' => ['string', Rule::in(self::CAPTCHA_PLACES)],
            'registration.captcha.hcaptcha_sitekey' => 'sometimes|nullable|string|max:200',
            'registration.captcha.hcaptcha_secret' => 'sometimes|nullable|string|max:500',
            'registration.captcha.turnstile_sitekey' => 'sometimes|nullable|string|max:200',
            'registration.captcha.turnstile_secret' => 'sometimes|nullable|string|max:500',
            'registration.captcha.cap_endpoint' => 'sometimes|nullable|url:https|max:300',
            'registration.captcha.cap_sitekey' => 'sometimes|nullable|string|max:200',
            'registration.captcha.cap_secret' => 'sometimes|nullable|string|max:500',

            'media' => 'sometimes|array',
            'media.max_photo_size' => 'sometimes|integer|min:100|max:1000000',
            'media.max_album_length' => 'sometimes|integer|min:1|max:20',
            'media.max_album_videos' => 'sometimes|integer|min:1|max:'.AlbumVideos::MAX,
            'media.max_caption_length' => 'sometimes|integer|min:5|max:10000',
            'media.max_altext_length' => 'sometimes|integer|min:5|max:40000',
            'media.media_types' => 'sometimes|array|min:1',
            'media.media_types.*' => ['string', Rule::in(self::MEDIA_TYPES)],
            'media.image_quality' => 'sometimes|integer|min:1|max:100',
            'media.optimize_image' => 'sometimes|boolean',
            'media.camera_details' => ['sometimes', 'string', Rule::in(CameraDetails::MODES)],
            'media.optimize_video' => 'sometimes|boolean',
            'media.post_embeds' => 'sometimes|boolean',
            'media.profile_embeds' => 'sometimes|boolean',
            'media.gifs' => 'sometimes|boolean',
            'media.klipy_key' => 'sometimes|nullable|string|max:200',

            'federation' => 'sometimes|array',
            'federation.activitypub' => 'sometimes|boolean',
            'federation.authorized_fetch' => 'sometimes|boolean',
            'federation.backfill_replies' => 'sometimes|boolean',
            'federation.backfill_profiles' => 'sometimes|boolean',
            'federation.migration' => 'sometimes|boolean',
            'federation.alt_text' => 'sometimes|boolean',
            'federation.translation' => 'sometimes|boolean',
            'federation.translation_source' => ['sometimes', 'string', Rule::in(TranslationModelService::SOURCES)],

            'moderation' => 'sometimes|array',
            'moderation.max_user_blocks' => 'sometimes|integer|min:0|max:5000',
            'moderation.max_user_mutes' => 'sometimes|integer|min:0|max:5000',
            'moderation.max_domain_blocks' => 'sometimes|integer|min:0|max:5000',
            'moderation.autofollow' => 'sometimes|boolean',
            'moderation.autofollow_accounts' => 'sometimes|array|max:'.self::MAX_AUTOFOLLOW,
            'moderation.autofollow_accounts.*' => 'string|max:120',

            'emails' => 'sometimes|array',
            'emails.digest' => 'sometimes|boolean',
            'emails.inactive' => 'sometimes|boolean',
            'emails.daily_limit' => 'sometimes|integer|min:0|max:'.EmailPreferenceService::MAX_DAILY_LIMIT,

            'storage' => 'sometimes|array',
            'storage.primary' => 'sometimes|in:local,cloud',
            'storage.source' => 'sometimes|in:env',
            'storage.cloud' => 'sometimes|array',
            'storage.cloud.key' => 'required_with:storage.cloud|string|max:300',
            'storage.cloud.secret' => 'required_with:storage.cloud|string|max:300',
            'storage.cloud.region' => 'required_with:storage.cloud|string|max:100',
            'storage.cloud.bucket' => 'required_with:storage.cloud|string|max:200',
            'storage.cloud.visibility' => 'required_with:storage.cloud|in:public,private',
            'storage.cloud.endpoint' => 'required_with:storage.cloud|url:https,http|max:300',
            'storage.cloud.url' => 'sometimes|nullable|url:https,http|max:300',
            'storage.cloud.path_style' => 'sometimes|boolean',
            'storage.enforce_limit' => 'sometimes|boolean',
            'storage.max_account_size' => 'sometimes|integer|min:50000|max:1000000000',

            'advanced' => 'sometimes|array',
            'advanced.oauth' => 'sometimes|boolean',
            'advanced.instagram_import' => 'sometimes|boolean',
            'advanced.year_review' => 'sometimes|boolean',
            'advanced.custom_css' => 'sometimes|nullable|string|max:5000',
            'advanced.show_custom_css' => 'sometimes|boolean',
        ], LandingLayoutService::rules('landing.layouts'), [
            'landing.layouts.server.options.run_by' => ['sometimes', 'nullable', 'string', Rule::in(array_column($this->admins(), 'profile_id'))],
        ]));

        $puts = [];

        if (isset($data['general'])) {
            $puts += $this->generalPuts($data['general']);
        }

        if (isset($data['appearance'])) {
            $puts += $this->map($data['appearance'], [
                'static_header' => ['instance.static_header.default', 'bool'],
                'static_header_locked' => ['instance.static_header.locked', 'bool'],
            ]);
        }

        if (isset($data['landing'])) {
            $puts += $this->landingPuts($data['landing']);
        }

        if (isset($data['registration'])) {
            $puts += $this->registrationPuts($data['registration']);
        }

        if (isset($data['media'])) {
            $puts += $this->mediaPuts($data['media']);
        }

        if (isset($data['federation'])) {
            $puts += $this->map($data['federation'], [
                'activitypub' => ['federation.activitypub.enabled', 'bool'],
                'authorized_fetch' => ['federation.activitypub.authorized_fetch', 'bool'],
                'backfill_replies' => ['federation.activitypub.backfill.enabled', 'bool'],
                'backfill_profiles' => ['federation.activitypub.profile_backfill.enabled', 'bool'],
                'migration' => ['federation.migration', 'bool'],
                'alt_text' => ['pixelfed.alt_text.federate', 'bool'],
                'translation' => ['translation.enabled', 'bool'],
                'translation_source' => ['translation.source', 'string'],
            ]);
        }

        if (isset($data['moderation'])) {
            $puts += $this->moderationPuts($data['moderation']);
        }

        if (isset($data['emails'])) {
            $puts += $this->map($data['emails'], [
                'digest' => ['instance.emails.digest.enabled', 'bool'],
                'inactive' => ['instance.emails.inactive.enabled', 'bool'],
                'daily_limit' => ['instance.emails.daily_limit', 'int'],
            ]);
        }

        if (isset($data['storage'])) {
            $puts += $this->storagePuts($data['storage']);
        }

        if (isset($data['advanced'])) {
            $puts += $this->map($data['advanced'], [
                'oauth' => ['pixelfed.oauth_enabled', 'bool'],
                'instagram_import' => ['pixelfed.import.instagram.enabled', 'bool'],
                'year_review' => ['pixelfed.year_review.enabled', 'bool'],
                'custom_css' => ['uikit.custom.css', 'string'],
                'show_custom_css' => ['uikit.show_custom.css', 'bool'],
            ]);
        }

        $changed = [];

        foreach ($puts as $key => $value) {
            if (! str_starts_with($key, 'filesystems.') && $this->same(config_cache($key), $value)) {
                continue;
            }

            ConfigCacheService::put($key, $value);
            $changed[] = $key;
        }

        $changed = [...$changed, ...BrandingService::update(Arr::only($data['branding'] ?? [], self::BRANDING))];

        if ($changed !== []) {
            foreach (self::CACHES as $key) {
                Cache::forget($key);
            }
            Config::refresh();
            AdminOverviewService::forgetSections();

            if (in_array(CloudDiskService::SOURCE_KEY, $changed, true)) {
                CloudDiskService::restartWorkers();
            }

            $this->audit($actor, 'settings.update', null, null, ['keys' => $changed]);
        }

        return $this->json($this->payload() + ['changed' => count($changed)]);
    }

    public function testEmail(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        abort_unless(filled($actor->email), 422, 'Your account has no email address.');

        try {
            Mail::raw(
                'This is a test email from '.config('pixelfed.domain.app').'. If you can read this, email is working.',
                function ($message) use ($actor) {
                    $message->to($actor->email)->subject('Test email from '.config_cache('app.name'));
                }
            );
        } catch (Throwable $e) {
            abort(422, 'The email could not be sent: '.Str::limit($e->getMessage(), 200));
        }

        $this->audit($actor, 'settings.test_email', null, null, []);

        return $this->json(['sent_to' => $actor->email]);
    }

    public function banner(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $request->validate([
            'banner' => ServerBannerService::rules(),
        ], [
            'banner.dimensions' => 'The banner must be at least '.ServerBannerService::MIN_WIDTH.' by '.ServerBannerService::MIN_HEIGHT.' pixels.',
            'banner.max' => 'The banner must be 5 MB or smaller.',
            'banner.mimes' => 'The banner must be a JPEG or PNG.',
        ]);

        ServerBannerService::store($request->file('banner'));

        $this->audit($actor, 'settings.banner', null, null, []);

        return $this->json(['banner' => ServerBannerService::url()]);
    }

    public function removeBanner(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        ServerBannerService::remove();

        $this->audit($actor, 'settings.banner_removed', null, null, []);

        return $this->json(['banner' => null]);
    }

    private function generalPuts(array $general): array
    {
        $puts = $this->map($general, [
            'name' => ['app.name', 'string'],
            'short_description' => ['app.short_description', 'string'],
            'description' => ['app.description', 'string'],
            'contact_email' => ['instance.email', 'string'],
            'admin' => ['instance.admin.pid', 'string'],
            'show_directory' => ['instance.landing.show_directory', 'bool'],
            'restricted' => ['instance.restricted.enabled', 'bool'],
        ]);

        if (array_key_exists('rules', $general)) {
            $rules = array_values(array_filter(array_map(fn ($rule) => trim(strip_tags((string) $rule)), $general['rules']), fn ($rule) => $rule !== ''));
            $puts['app.rules'] = json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $landing
     * @return array<string, mixed>
     */
    private function landingPuts(array $landing): array
    {
        $puts = $this->map($landing, [
            'layout' => ['instance.landing.layout', 'string'],
            'min_likes' => ['instance.landing.popular_min_likes', 'int'],
        ]);

        if (isset($landing['layouts']) && is_array($landing['layouts'])) {
            $puts['instance.landing.layouts'] = LandingLayoutService::encode(LandingLayoutService::merge($landing['layouts']));
        }

        if (array_key_exists('creators', $landing)) {
            $ids = array_values(array_map('strval', $landing['creators']));
            $current = LandingContentService::creatorIds();
            $profiles = Profile::whereIn('id', $ids)->get()->keyBy('id');
            $keep = [];

            foreach ($ids as $id) {
                $profile = $profiles->get($id);
                $problem = $profile ? LandingContentService::eligibility($profile) : 'Account not found';

                if ($problem !== null && ! ($profile && in_array($id, $current, true))) {
                    throw ValidationException::withMessages([
                        'landing.creators' => ($profile ? '@'.$profile->username : 'An account').' cannot be featured: '.strtolower($problem).'.',
                    ]);
                }

                if ($profile) {
                    $keep[] = $id;
                }
            }

            $puts['instance.landing.featured_creators'] = json_encode($keep);
        }

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $registration
     * @return array<string, mixed>
     */
    private function registrationPuts(array $registration): array
    {
        $puts = $this->map($registration, [
            'email_verification' => ['pixelfed.enforce_email_verification', 'bool'],
            'min_age' => ['pixelfed.min_registration_age', 'int'],
            'app_signup' => ['pixelfed.allow_app_registration', 'bool'],
            'app_signup_attempts' => ['pixelfed.app_registration_rate_limit_attempts', 'int'],
            'app_signup_decay' => ['pixelfed.app_registration_rate_limit_decay', 'int'],
            'app_confirm_attempts' => ['pixelfed.app_registration_confirm_rate_limit_attempts', 'int'],
            'app_confirm_decay' => ['pixelfed.app_registration_confirm_rate_limit_decay', 'int'],
        ]);

        if (isset($registration['mode'])) {
            $puts['pixelfed.open_registration'] = $registration['mode'] === 'open';
            $puts['instance.curated_registration.enabled'] = $registration['mode'] === 'approval';
        }

        if (isset($registration['captcha'])) {
            $puts += $this->captchaPuts($registration['captcha']);
        }

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $captcha
     * @return array<string, mixed>
     */
    private function captchaPuts(array $captcha): array
    {
        $puts = [];
        $driver = (string) $captcha['driver'];

        foreach (['hcaptcha_sitekey' => 'captcha.hcaptcha.sitekey', 'turnstile_sitekey' => 'captcha.turnstile.sitekey', 'cap_endpoint' => 'captcha.cap.endpoint', 'cap_sitekey' => 'captcha.cap.sitekey'] as $field => $key) {
            if (array_key_exists($field, $captcha)) {
                $puts[$key] = trim((string) ($captcha[$field] ?? ''));
            }
        }

        foreach (['hcaptcha_secret' => 'captcha.hcaptcha.secret', 'turnstile_secret' => 'captcha.turnstile.secret', 'cap_secret' => 'captcha.cap.secret'] as $field => $key) {
            $value = trim((string) ($captcha[$field] ?? ''));
            if ($value !== '' && ! str_contains($value, '*')) {
                $puts[$key] = $value;
            }
        }

        if ($captcha['enabled']) {
            $sitekey = $puts['captcha.'.$driver.'.sitekey'] ?? config_cache('captcha.'.$driver.'.sitekey');
            $secret = $puts['captcha.'.$driver.'.secret'] ?? config_cache('captcha.'.$driver.'.secret');
            $endpointOk = $driver !== 'cap' || filled($puts['captcha.cap.endpoint'] ?? config_cache('captcha.cap.endpoint'));

            abort_unless(filled($sitekey) && filled($secret) && $endpointOk, 422, 'Add the site key and secret for '.$this->captchaName($driver).' before turning captcha on.');
        }

        $puts['captcha.enabled'] = (bool) $captcha['enabled'];
        $puts['captcha.driver'] = $driver;

        foreach (self::CAPTCHA_PLACES as $place) {
            $puts['captcha.active.'.$place] = in_array($place, $captcha['places'], true);
        }

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $media
     * @return array<string, mixed>
     */
    private function mediaPuts(array $media): array
    {
        $puts = $this->map($media, [
            'max_photo_size' => ['pixelfed.max_photo_size', 'int'],
            'max_album_length' => ['pixelfed.max_album_length', 'int'],
            'max_album_videos' => ['pixelfed.max_album_videos', 'int'],
            'max_caption_length' => ['pixelfed.max_caption_length', 'int'],
            'max_altext_length' => ['pixelfed.max_altext_length', 'int'],
            'image_quality' => ['pixelfed.image_quality', 'int'],
            'optimize_image' => ['pixelfed.optimize_image', 'bool'],
            'camera_details' => ['media.camera_details', 'string'],
            'optimize_video' => ['pixelfed.optimize_video', 'bool'],
            'post_embeds' => ['instance.embed.post', 'bool'],
            'profile_embeds' => ['instance.embed.profile', 'bool'],
            'gifs' => ['klipy.enabled', 'bool'],
        ]);

        $key = trim((string) ($media['klipy_key'] ?? ''));

        if ($key !== '' && ! str_contains($key, '*')) {
            abort_unless(preg_match('/^[^\s\/?#]{8,200}$/', $key) === 1, 422, 'That does not look like a KLIPY API key.');
            $puts['klipy.api_key'] = $key;
        }

        if (isset($media['media_types'])) {
            $types = array_values(array_intersect(self::MEDIA_TYPES, $media['media_types']));

            abort_if(! array_filter($types, fn ($type) => str_starts_with($type, 'image/')), 422, 'Allow at least one photo format.');

            $puts['pixelfed.media_types'] = implode(',', $types);
        }

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $moderation
     * @return array<string, mixed>
     */
    private function moderationPuts(array $moderation): array
    {
        $puts = $this->map($moderation, [
            'max_user_blocks' => ['instance.user_filters.max_user_blocks', 'int'],
            'max_user_mutes' => ['instance.user_filters.max_user_mutes', 'int'],
            'max_domain_blocks' => ['instance.user_filters.max_domain_blocks', 'int'],
            'autofollow' => ['account.autofollow', 'bool'],
        ]);

        if (array_key_exists('autofollow_accounts', $moderation)) {
            $names = array_values(array_unique(array_filter(array_map(fn ($name) => ltrim(trim((string) $name), '@'), $moderation['autofollow_accounts']))));
            $found = $names === [] ? [] : User::query()->whereIn('username', $names)->whereNull('status')->pluck('username')->all();
            $byName = array_combine(array_map('strtolower', $found), $found);
            $missing = array_values(array_filter($names, fn ($name) => ! isset($byName[strtolower($name)])));

            if ($missing !== []) {
                abort(422, 'Nobody here is called @'.$missing[0].'.');
            }

            $puts['account.autofollow_usernames'] = implode(',', array_values(array_unique(array_map(fn ($name) => $byName[strtolower($name)], $names))));
        }

        $enabled = $puts['account.autofollow'] ?? (bool) config_cache('account.autofollow');
        $accounts = $puts['account.autofollow_usernames'] ?? (string) config_cache('account.autofollow_usernames');

        abort_if($enabled && trim((string) $accounts) === '', 422, 'Pick at least one account to follow before turning this on.');

        return $puts;
    }

    /**
     * @param  array<string, mixed>  $storage
     * @return array<string, mixed>
     */
    private function storagePuts(array $storage): array
    {
        $puts = $this->map($storage, [
            'enforce_limit' => ['pixelfed.enforce_account_limit', 'bool'],
            'max_account_size' => ['pixelfed.max_account_size', 'int'],
        ]);

        $prefix = 'filesystems.disks.'.CloudDiskService::name().'.';
        $current = CloudDiskService::config();

        if (($storage['source'] ?? null) === 'env') {
            if (CloudDiskService::source() === 'settings') {
                abort_unless(CloudDiskService::envReady(), 422, 'There are no S3 keys in .env.');
                abort_unless($this->storageWorks(CloudDiskService::env()), 422, 'The S3 settings in .env did not work, or the bucket does not allow writes. Nothing was saved.');

                $puts[CloudDiskService::SOURCE_KEY] = 'env';
            }
        } elseif (isset($storage['cloud'])) {
            $cloud = $storage['cloud'];
            $next = [
                'key' => str_contains($cloud['key'], '*') ? (string) ($current['key'] ?? '') : $cloud['key'],
                'secret' => str_contains($cloud['secret'], '*') ? (string) ($current['secret'] ?? '') : $cloud['secret'],
                'region' => $cloud['region'],
                'bucket' => $cloud['bucket'],
                'visibility' => $cloud['visibility'],
                'endpoint' => $cloud['endpoint'],
                'url' => $cloud['url'] ?? null,
                'use_path_style_endpoint' => (bool) ($cloud['path_style'] ?? false),
            ];

            if (array_filter($next, fn ($value, $field) => ! $this->same($current[$field] ?? null, $value), ARRAY_FILTER_USE_BOTH) !== []) {
                abort_unless($this->storageWorks($next), 422, 'Those storage credentials did not work, or the bucket does not allow writes. Nothing was saved.');

                $current = $next;
                $puts += Arr::prependKeysWith($next, $prefix);
                $puts[CloudDiskService::SOURCE_KEY] = CloudDiskService::name();
            }
        }

        if (isset($storage['primary'])) {
            $cloud = $storage['primary'] === 'cloud';

            abort_if($cloud && (blank($current['key'] ?? null) || blank($current['secret'] ?? null)), 422, 'Set up cloud storage before you switch to it.');

            $puts['pixelfed.cloud_storage'] = $cloud;
        }

        return $puts;
    }

    private function storageWorks(array $disk): bool
    {
        try {
            return (bool) FilesystemService::getVerifyCredentials($disk['key'], $disk['secret'], $disk['region'], $disk['bucket'], $disk['endpoint'], $disk['use_path_style_endpoint'] ?? false);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, array{0: string, 1: string}>  $map
     * @return array<string, mixed>
     */
    private function map(array $input, array $map): array
    {
        $out = [];

        foreach ($map as $field => [$key, $type]) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $value = $input[$field];
            $out[$key] = match ($type) {
                'bool' => (bool) $value,
                'int' => (int) $value,
                default => $value === null ? '' : trim((string) $value),
            };
        }

        return $out;
    }

    private function same(mixed $current, mixed $next): bool
    {
        if (is_bool($next)) {
            return (bool) $current === $next;
        }

        if (is_int($next)) {
            return is_numeric($current) && (int) $current === $next;
        }

        return (string) ($current === false ? '' : $current) === (string) ($next ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $types = array_filter(array_map('trim', explode(',', (string) config_cache('pixelfed.media_types'))));
        $rules = json_decode((string) config_cache('app.rules'), true);
        $autofollow = trim((string) config_cache('account.autofollow_usernames'));
        $disk = CloudDiskService::config();
        $creators = LandingContentService::creatorIds();
        $profiles = Profile::whereIn('id', $creators)->get()->keyBy('id');
        $layouts = LandingLayoutService::layouts();
        $layouts['server']['options']['run_by'] = LandingLayoutService::runById($layouts['server']['options']['run_by']);

        return [
            'general' => [
                'name' => (string) config_cache('app.name'),
                'short_description' => (string) config_cache('app.short_description'),
                'description' => (string) config_cache('app.description'),
                'contact_email' => (string) (config_cache('instance.email') ?: ''),
                'admin' => filled(config_cache('instance.admin.pid')) ? (string) config_cache('instance.admin.pid') : null,
                'show_directory' => (bool) config_cache('instance.landing.show_directory'),
                'restricted' => PublicContentService::restricted(),
                'rules' => is_array($rules) ? array_values(array_map('strval', $rules)) : [],
            ],
            'banner' => ServerBannerService::url(),
            'branding' => Arr::only(BrandingService::state(), self::BRANDING),
            'brand' => BrandingService::admin(),
            'appearance' => [
                'static_header' => (bool) config_cache('instance.static_header.default'),
                'static_header_locked' => (bool) config_cache('instance.static_header.locked'),
            ],
            'landing' => [
                'layout' => LandingLayoutService::layout(),
                'layouts' => $layouts,
                'min_likes' => LandingContentService::minLikes(),
                'creators' => $creators,
            ],
            'registration' => [
                'mode' => match (AdminOverviewService::registration()) {
                    'open' => 'open',
                    'filtered' => 'approval',
                    default => 'closed',
                },
                'email_verification' => (bool) config_cache('pixelfed.enforce_email_verification'),
                'min_age' => (int) (config_cache('pixelfed.min_registration_age') ?: 16),
                'app_signup' => (bool) config_cache('pixelfed.allow_app_registration'),
                'app_signup_attempts' => (int) config_cache('pixelfed.app_registration_rate_limit_attempts'),
                'app_signup_decay' => (int) config_cache('pixelfed.app_registration_rate_limit_decay'),
                'app_confirm_attempts' => (int) config_cache('pixelfed.app_registration_confirm_rate_limit_attempts'),
                'app_confirm_decay' => (int) config_cache('pixelfed.app_registration_confirm_rate_limit_decay'),
                'captcha' => [
                    'enabled' => (bool) config_cache('captcha.enabled'),
                    'driver' => in_array(config_cache('captcha.driver'), self::CAPTCHA_DRIVERS, true) ? config_cache('captcha.driver') : 'hcaptcha',
                    'places' => array_values(array_filter(self::CAPTCHA_PLACES, fn ($place) => (bool) config_cache('captcha.active.'.$place))),
                    'hcaptcha_sitekey' => (string) (config_cache('captcha.hcaptcha.sitekey') ?: ''),
                    'hcaptcha_secret' => $this->mask(config_cache('captcha.hcaptcha.secret')),
                    'turnstile_sitekey' => (string) (config_cache('captcha.turnstile.sitekey') ?: ''),
                    'turnstile_secret' => $this->mask(config_cache('captcha.turnstile.secret')),
                    'cap_endpoint' => (string) (config_cache('captcha.cap.endpoint') ?: ''),
                    'cap_sitekey' => (string) (config_cache('captcha.cap.sitekey') ?: ''),
                    'cap_secret' => $this->mask(config_cache('captcha.cap.secret')),
                ],
            ],
            'media' => [
                'max_photo_size' => (int) config_cache('pixelfed.max_photo_size'),
                'max_album_length' => (int) config_cache('pixelfed.max_album_length'),
                'max_album_videos' => AlbumVideos::limit(),
                'max_caption_length' => (int) config_cache('pixelfed.max_caption_length'),
                'max_altext_length' => (int) config_cache('pixelfed.max_altext_length'),
                'media_types' => array_values(array_intersect(self::MEDIA_TYPES, $types)),
                'image_quality' => (int) config_cache('pixelfed.image_quality'),
                'optimize_image' => (bool) config_cache('pixelfed.optimize_image'),
                'camera_details' => CameraDetails::mode(),
                'optimize_video' => (bool) config_cache('pixelfed.optimize_video'),
                'post_embeds' => (bool) config_cache('instance.embed.post'),
                'profile_embeds' => (bool) config_cache('instance.embed.profile'),
                'gifs' => (bool) config_cache('klipy.enabled'),
                'klipy_key' => $this->mask(config_cache('klipy.api_key')),
            ],
            'federation' => [
                'activitypub' => (bool) config_cache('federation.activitypub.enabled'),
                'authorized_fetch' => (bool) config_cache('federation.activitypub.authorized_fetch'),
                'island' => FederationPolicy::island(),
                'backfill_replies' => (bool) config_cache('federation.activitypub.backfill.enabled'),
                'backfill_profiles' => (bool) config_cache('federation.activitypub.profile_backfill.enabled'),
                'migration' => (bool) config_cache('federation.migration'),
                'alt_text' => AltTextService::sends(),
                'translation' => TranslationModelService::enabled(),
                'translation_source' => TranslationModelService::source(),
            ],
            'moderation' => [
                'max_user_blocks' => (int) config_cache('instance.user_filters.max_user_blocks'),
                'max_user_mutes' => (int) config_cache('instance.user_filters.max_user_mutes'),
                'max_domain_blocks' => (int) config_cache('instance.user_filters.max_domain_blocks'),
                'autofollow' => (bool) config_cache('account.autofollow'),
                'autofollow_accounts' => $autofollow === '' ? [] : array_values(array_filter(explode(',', $autofollow))),
            ],
            'email' => [
                'mailer' => (string) config('mail.default'),
                'host' => (string) (config('mail.mailers.'.config('mail.default').'.host') ?? ''),
                'port' => config('mail.mailers.'.config('mail.default').'.port') ? (int) config('mail.mailers.'.config('mail.default').'.port') : null,
                'encryption' => (string) (config('mail.mailers.'.config('mail.default').'.scheme') ?? config('mail.mailers.'.config('mail.default').'.encryption') ?? ''),
                'from_address' => (string) (config('mail.from.address') ?? ''),
                'from_name' => (string) (config('mail.from.name') ?? ''),
            ],
            'emails' => [
                'digest' => EmailPreferenceService::enabled(EmailPreferenceService::DIGEST),
                'inactive' => EmailPreferenceService::enabled(EmailPreferenceService::INACTIVE),
                'daily_limit' => EmailPreferenceService::dailyLimit(),
            ],
            'storage' => [
                'primary' => (bool) config_cache('pixelfed.cloud_storage') ? 'cloud' : 'local',
                'cloud_disk' => CloudDiskService::name(),
                'cloud_ready' => CloudDiskService::ready(),
                'source' => CloudDiskService::source(),
                'env_ready' => CloudDiskService::envReady(),
                'cloud' => [
                    'key' => $this->mask($disk['key'] ?? null),
                    'secret' => $this->mask($disk['secret'] ?? null),
                    'region' => (string) ($disk['region'] ?? ''),
                    'bucket' => (string) ($disk['bucket'] ?? ''),
                    'visibility' => ($disk['visibility'] ?? null) === 'private' ? 'private' : 'public',
                    'endpoint' => (string) ($disk['endpoint'] ?? ''),
                    'url' => (string) ($disk['url'] ?? ''),
                    'path_style' => (bool) ($disk['use_path_style_endpoint'] ?? false),
                ],
                'enforce_limit' => (bool) config_cache('pixelfed.enforce_account_limit'),
                'max_account_size' => (int) config_cache('pixelfed.max_account_size'),
            ],
            'advanced' => [
                'oauth' => (bool) config_cache('pixelfed.oauth_enabled'),
                'instagram_import' => (bool) config_cache('pixelfed.import.instagram.enabled'),
                'year_review' => YearReviewService::enabled(),
                'custom_css' => (string) (config_cache('uikit.custom.css') ?: ''),
                'show_custom_css' => (bool) config_cache('uikit.show_custom.css'),
            ],
            'options' => [
                'admins' => $this->admins(),
                'suggested_rules' => $this->suggestedRules(),
                'media_types' => self::MEDIA_TYPES,
                'captcha_drivers' => self::CAPTCHA_DRIVERS,
                'captcha_places' => self::CAPTCHA_PLACES,
                'max_rules' => self::MAX_RULES,
                'max_autofollow' => self::MAX_AUTOFOLLOW,
                'domain' => config('pixelfed.domain.app'),
                'creators' => array_values(array_filter(array_map(
                    fn (string $id) => ($profile = $profiles->get($id)) ? LandingContentService::adminRow($profile) : null,
                    $creators
                ))),
                'max_creators' => LandingContentService::MAX_CREATORS,
                'mosaic_minimum' => LandingContentService::MOSAIC_MINIMUM,
            ],
        ];
    }

    private function captchaName(string $driver): string
    {
        return match ($driver) {
            'turnstile' => 'Turnstile',
            'cap' => 'Cap',
            default => 'hCaptcha',
        };
    }

    private function mask(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        if ($value === '') {
            return '';
        }

        if (strlen($value) < 8) {
            return str_repeat('*', strlen($value));
        }

        return Str::mask($value, '*', 4, -4);
    }

    /**
     * @return array<int, array{profile_id: string, username: string, avatar: string|null}>
     */
    private function admins(): array
    {
        return once(function () {
            return User::query()
                ->where('is_admin', true)
                ->whereNull('status')
                ->whereNotNull('profile_id')
                ->orderBy('id')
                ->limit(100)
                ->get(['id', 'username', 'profile_id'])
                ->map(function (User $user) {
                    $account = AccountService::get($user->profile_id, true);

                    return [
                        'profile_id' => (string) $user->profile_id,
                        'username' => (string) $user->username,
                        'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
                    ];
                })
                ->all();
        });
    }

    /**
     * @return array<int, string>
     */
    private function suggestedRules(): array
    {
        try {
            $rules = BeagleService::getDefaultRules();
        } catch (Throwable) {
            return [];
        }

        if (! is_array($rules)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($rule) => is_array($rule) ? (string) ($rule['text'] ?? $rule['rule'] ?? '') : (string) $rule,
            $rules
        )));
    }
}
