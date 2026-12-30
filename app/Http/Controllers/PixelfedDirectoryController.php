<?php

namespace App\Http\Controllers;

use App\Models\ConfigCache;
use App\Models\User;
use App\Services\AccountService;
use App\Services\InstanceService;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PixelfedDirectoryController extends Controller
{
    public function get(Request $request): JsonResponse
    {
        if (! $request->filled('sk')) {
            abort(404);
        }

        if (! config_cache('pixelfed.directory.submission-key')) {
            abort(404);
        }

        if (! hash_equals(config_cache('pixelfed.directory.submission-key'), $request->input('sk'))) {
            abort(403);
        }

        $res = $this->buildListing();

        return response()->json($res, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function buildListing()
    {
        $res = config_cache('pixelfed.directory');
        if ($res) {
            $res = is_string($res) ? json_decode($res, true) : $res;
        }

        $res['_domain'] = config_cache('pixelfed.domain.app');
        $res['_sk'] = config_cache('pixelfed.directory.submission-key');
        $res['_ts'] = config_cache('pixelfed.directory.submission-ts');
        $res['version'] = config_cache('pixelfed.version');

        if (empty($res['summary'])) {
            $res['summary'] = ConfigCache::whereK('app.short_description')->value('v');
        }

        if (isset($res['admin'])) {
            $res['admin'] = $this->adminAccount($res['admin']);
        }

        if (isset($res['banner_image']) && ! empty($res['banner_image'])) {
            $res['banner_image'] = url(Storage::url($res['banner_image']));
        }

        if (isset($res['favourite_posts'])) {
            $res['favourite_posts'] = collect($res['favourite_posts'])->map(function ($id) {
                return StatusService::get($id);
            })
                ->filter(function ($post) {
                    return $post && isset($post['account']);
                })
                ->map(function ($post) {
                    return [
                        'avatar' => $post['account']['avatar'],
                        'display_name' => $post['account']['display_name'],
                        'username' => $post['account']['username'],
                        'media' => $post['media_attachments'][0]['url'],
                        'url' => $post['url'],
                    ];
                })
                ->values();
        }

        $guidelines = ConfigCache::whereK('app.rules')->first();
        if ($guidelines) {
            $res['community_guidelines'] = json_decode($guidelines->v, true);
        }

        $openRegistration = (bool) config_cache('pixelfed.open_registration');
        $res['open_registration'] = $openRegistration;

        $curatedOnboarding = (bool) config_cache('instance.curated_registration.enabled');
        $res['curated_onboarding'] = $curatedOnboarding;

        // Cast the stored config value (not the ConfigCache model, which as an
        // object always casts to true) so these flags reflect the admin's
        // settings, matching the admin DirectoryController checks.
        $res['oauth_enabled'] = (bool) config_cache('pixelfed.oauth_enabled') &&
            (file_exists(storage_path('oauth-public.key')) || config_cache('passport.public_key')) &&
            (file_exists(storage_path('oauth-private.key')) || config_cache('passport.private_key'));

        $res['activitypub_enabled'] = (bool) config_cache('federation.activitypub.enabled');

        $res['feature_config'] = [
            'media_types' => explode(',', config_cache('pixelfed.media_types')),
            'image_quality' => config_cache('pixelfed.image_quality'),
            'optimize_image' => (bool) config_cache('pixelfed.optimize_image'),
            'max_photo_size' => config_cache('pixelfed.max_photo_size'),
            'max_caption_length' => config_cache('pixelfed.max_caption_length'),
            'max_altext_length' => config_cache('pixelfed.max_altext_length'),
            'enforce_account_limit' => (bool) config_cache('pixelfed.enforce_account_limit'),
            'max_account_size' => config_cache('pixelfed.max_account_size'),
            'max_album_length' => config_cache('pixelfed.max_album_length'),
            'account_deletion' => (bool) config_cache('pixelfed.account_deletion'),
        ];

        // Eligibility must match the admin DirectoryController::limitProblems() so
        // the submission payload agrees with what the admin panel shows.
        $validator = Validator::make($res['feature_config'], [
            'media_types' => [
                'required',
                function ($attribute, $value, $fail) {
                    $types = is_array($value) ? $value : collect($value)->toArray();
                    if (! in_array('image/jpeg', $types) || ! in_array('image/png', $types)) {
                        $fail('You must enable image/jpeg and image/png support.');
                    }
                },
            ],
            'image_quality' => 'exclude_unless:optimize_image,true|required|integer|min:75|max:100',
            'max_altext_length' => 'required|integer|min:1000|max:5000',
            'max_photo_size' => 'required|integer|min:15000|max:100000',
            'max_account_size' => 'exclude_unless:enforce_account_limit,true|required|integer|min:1000000',
            'max_album_length' => 'required|integer|min:4|max:20',
            'account_deletion' => 'required|accepted',
            'max_caption_length' => 'required|integer|min:500|max:10000',
        ]);

        $res['is_eligible'] = (bool) (($res['open_registration'] || $res['curated_onboarding']) &&
            $res['oauth_enabled'] &&
            $res['activitypub_enabled'] &&
            count($validator->errors()) === 0 &&
            $this->validVal($res, 'admin') &&
            $this->validVal($res, 'summary', null, 10) &&
            $this->validVal($res, 'favourite_posts', 3) &&
            $this->validVal($res, 'contact_email') &&
            $this->validVal($res, 'privacy_pledge') &&
            $this->validVal($res, 'location'));

        if (config_cache('pixelfed.directory.testimonials')) {
            $res['testimonials'] = collect(json_decode(config_cache('pixelfed.directory.testimonials'), true))
                ->map(function ($testimonial) {
                    $profile = AccountService::get($testimonial['profile_id'], true);

                    return ! $profile ? null : [
                        'profile' => [
                            'username' => $profile['username'],
                            'display_name' => $profile['display_name'],
                            'avatar' => $profile['avatar'],
                            'created_at' => $profile['created_at'],
                        ],
                        'body' => $testimonial['body'],
                    ];
                })
                ->filter()
                ->values();
        }

        $res['features_enabled'] = [
            'stories' => (bool) config_cache('instance.stories.enabled'),
        ];

        $statusesCount = InstanceService::totalLocalStatuses();
        $usersCount = Cache::remember('api:nodeinfo:users', 43200, function () {
            return User::count();
        });
        $res['stats'] = [
            'user_count' => (int) $usersCount,
            'post_count' => (int) $statusesCount,
        ];

        $res['primary_locale'] = config('app.locale');
        $hash = hash('sha256', json_encode($res));
        $res['_hash'] = $hash;
        ksort($res);

        return $res;
    }

    protected function adminAccount(mixed $id): ?array
    {
        $profiles = User::query()->where('is_admin', true)->pluck('profile_id', 'id');

        return AccountService::get($profiles->get($id) ?? $id, true);
    }

    protected function validVal($res, $val, $count = false, $minLen = false)
    {
        if (! isset($res[$val])) {
            return false;
        }

        if ($count) {
            return count($res[$val]) >= $count;
        }

        if ($minLen) {
            return strlen($res[$val]) >= $minLen;
        }

        return $res[$val];
    }
}
