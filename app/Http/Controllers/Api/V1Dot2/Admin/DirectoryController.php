<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Http\Controllers\PixelfedDirectoryController;
use App\Models\ConfigCache;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\AdminOverviewService;
use App\Services\ConfigCacheService;
use App\Services\LandingContentService;
use App\Services\StatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use League\ISO3166\ISO3166;
use Throwable;

class DirectoryController extends AdminApiController
{
    public const TOPICS = ['Photography', 'Film', 'Art', 'Nature', 'Local', 'Travel', 'Pets', 'Food', 'Street', 'Wildlife', 'Architecture', 'Portraits'];

    public const MAX_TOPICS = 3;

    public const MAX_LANGUAGES = 3;

    public const MIN_POSTS = 3;

    public const MAX_POSTS = 12;

    public const MAX_TESTIMONIALS = 10;

    public const DIRECTORY_URL = 'https://pixelfed.org';

    private const STATE_KEY = 'pf:admin:directory:state:v1';

    private const PEOPLE_KEY = 'pf:admin:directory:people:v1';

    private const POPULAR_KEY = 'pf:admin:directory:popular:v1';

    private const PROTECTED_HEADERS = [
        'public/headers/.gitignore',
        'public/headers/default.jpg',
        'public/headers/missing.png',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'directory');

        return $this->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $data = $request->validate([
            'summary' => 'present|nullable|string|max:140',
            'topics' => 'present|array|max:'.self::MAX_TOPICS,
            'topics.*' => ['string', Rule::in(self::TOPICS)],
            'languages' => 'present|array|max:'.self::MAX_LANGUAGES,
            'languages.*' => ['string', Rule::in(array_column($this->languages(), 'code'))],
            'location' => ['present', 'nullable', 'string', Rule::in($this->countries())],
            'contact_email' => 'present|nullable|email:rfc|max:120',
            'admin' => ['present', 'nullable', 'string', Rule::in(array_column($this->admins(), 'id'))],
            'privacy_pledge' => 'required|boolean',
            'show_users' => 'required|boolean',
            'show_registration' => 'required|boolean',
            'posts' => 'present|array|max:'.self::MAX_POSTS,
            'posts.*' => 'distinct|regex:/^\d+$/',
        ]);

        $posts = $this->eligiblePosts($data['posts']);

        abort_if(count($posts) !== count($data['posts']), 422, 'Featured posts must be public photo posts from people here.');

        $listing = $this->stored();
        $listing['summary'] = trim(strip_tags((string) ($data['summary'] ?? '')));
        $listing['topics'] = array_values(array_unique($data['topics']));
        $listing['languages'] = array_values(array_unique($data['languages']));
        $listing['location'] = $data['location'];
        $listing['contact_email'] = $data['contact_email'];
        $listing['admin'] = $data['admin'];
        $listing['privacy_pledge'] = (bool) $data['privacy_pledge'];
        $listing['show_users'] = (bool) $data['show_users'];
        $listing['show_registration'] = (bool) $data['show_registration'];
        $listing['favourite_posts'] = $posts;

        $this->store($listing);

        $this->audit($actor, 'directory.update', null, null, [
            'fields' => array_keys($data),
        ]);

        return $this->json($this->payload());
    }

    public function banner(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $request->validate([
            'banner' => 'required|file|mimes:jpg,jpeg,png|max:5000|dimensions:min_width=1500,min_height=500',
        ]);

        collect(Storage::files('public/headers'))
            ->reject(fn ($name) => in_array($name, self::PROTECTED_HEADERS, true))
            ->each(fn ($name) => Storage::delete($name));

        $path = $request->file('banner')->storePublicly('public/headers');

        abort_unless(is_string($path), 500, 'The banner could not be saved.');

        $listing = $this->stored();
        $listing['banner_image'] = $path;
        $this->store($listing);

        ConfigCacheService::put('app.banner_image', url(Storage::url($path)));
        Cache::forget('api:v1:instance-data-response-v1');

        $this->audit($actor, 'directory.banner', null, null, []);

        return $this->json($this->payload());
    }

    public function removeBanner(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        collect(Storage::files('public/headers'))
            ->reject(fn ($name) => in_array($name, self::PROTECTED_HEADERS, true))
            ->each(fn ($name) => Storage::delete($name));

        $listing = $this->stored();
        $listing['banner_image'] = 'public/headers/default.jpg';
        $this->store($listing);

        ConfigCacheService::put('app.banner_image', url(Storage::url('public/headers/default.jpg')));
        Cache::forget('api:v1:instance-data-response-v1');

        $this->audit($actor, 'directory.banner_removed', null, null, []);

        return $this->json($this->payload());
    }

    public function posts(Request $request): JsonResponse
    {
        $this->staff($request, 'directory');

        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:300',
        ]);

        $q = trim((string) ($data['q'] ?? ''));

        if ($q !== '') {
            $id = preg_match('/(\d{6,})\/?(?:[?#].*)?$/', $q, $match) ? $match[1] : null;
            $ids = $id ? $this->eligiblePosts([$id]) : [];

            return $this->json(['data' => $this->previews($ids)]);
        }

        $ids = Cache::remember(self::POPULAR_KEY, 86400, function () {
            return $this->eligibleQuery()
                ->orderByDesc('likes_count')
                ->limit(48)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();
        });

        return $this->json(['data' => $this->previews($ids)]);
    }

    public function storeTestimonial(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $data = $request->validate([
            'username' => 'required|string|max:120',
            'body' => 'required|string|min:5|max:500',
        ]);

        $user = User::query()
            ->where('username', ltrim(trim($data['username']), '@'))
            ->whereNull('status')
            ->first();

        abort_unless($user && $user->profile_id, 422, 'Nobody here has that username.');

        $testimonials = $this->storedTestimonials();

        abort_if(collect($testimonials)->contains('profile_id', (string) $user->profile_id), 422, 'This person already has a testimonial. Edit it instead.');
        abort_if(count($testimonials) >= self::MAX_TESTIMONIALS, 422, 'You can show up to '.self::MAX_TESTIMONIALS.' testimonials.');

        $testimonials[] = [
            'profile_id' => (string) $user->profile_id,
            'username' => $user->username,
            'body' => trim(strip_tags($data['body'])),
        ];

        $this->storeTestimonials($testimonials);
        $this->audit($actor, 'directory.testimonial.create', 'profile', (int) $user->profile_id, []);

        return $this->json($this->payload(), 201);
    }

    public function updateTestimonial(Request $request, string $profileId): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $data = $request->validate([
            'body' => 'required|string|min:5|max:500',
        ]);

        $testimonials = $this->storedTestimonials();
        $found = false;

        foreach ($testimonials as $i => $testimonial) {
            if ((string) ($testimonial['profile_id'] ?? '') === $profileId) {
                $testimonials[$i]['body'] = trim(strip_tags($data['body']));
                $found = true;
            }
        }

        abort_unless($found, 404, 'That testimonial is gone.');

        $this->storeTestimonials($testimonials);
        $this->audit($actor, 'directory.testimonial.update', 'profile', (int) $profileId, []);

        return $this->json($this->payload());
    }

    public function destroyTestimonial(Request $request, string $profileId): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $testimonials = array_values(array_filter(
            $this->storedTestimonials(),
            fn ($testimonial) => (string) ($testimonial['profile_id'] ?? '') !== $profileId
        ));

        $this->storeTestimonials($testimonials);
        $this->audit($actor, 'directory.testimonial.delete', 'profile', (int) $profileId, []);

        return $this->json($this->payload());
    }

    public function submit(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        $checks = $this->checks($this->stored());
        $missing = array_values(array_filter($checks, fn ($check) => ! $check['ok']));

        if ($missing !== []) {
            abort(422, 'Not ready to list yet: '.strtolower($missing[0]['label']).'.');
        }

        $resubmit = (bool) config_cache('pixelfed.directory.submission-key');

        ConfigCacheService::put('pixelfed.directory.submission-key', Str::random(random_int(40, 69)));
        ConfigCacheService::put('pixelfed.directory.submission-ts', now());

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->post(self::DIRECTORY_URL.'/api/v1/directory/submission', (new PixelfedDirectoryController)->buildListing());
            $ok = $response->successful();
        } catch (Throwable) {
            $ok = false;
        }

        abort_unless($ok, 502, 'pixelfed.org did not take the listing. Try again in a few minutes.');

        ConfigCacheService::put('pixelfed.directory.has_submitted', true);
        ConfigCacheService::put('pixelfed.directory.latest_response', now()->toIso8601String());
        Cache::forget(self::STATE_KEY);

        $this->audit($actor, $resubmit ? 'directory.sync' : 'directory.submit', null, null, []);

        return $this->json($this->payload());
    }

    public function remove(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'directory', true);

        ConfigCacheService::put('pixelfed.directory.submission-key', '');
        ConfigCacheService::put('pixelfed.directory.has_submitted', false);
        Cache::forget(self::STATE_KEY);

        $this->audit($actor, 'directory.remove', null, null, []);

        return $this->json($this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $listing = $this->stored();
        $checks = $this->checks($listing);
        $banner = $listing['banner_image'] ?? null;
        $defaultLanguage = $this->defaultLanguage();

        return [
            'domain' => config('pixelfed.domain.app'),
            'version' => config('pixelfed.version'),
            'listing' => [
                'summary' => $this->summary($listing),
                'topics' => array_values(array_intersect((array) ($listing['topics'] ?? []), self::TOPICS)),
                'languages' => array_values((array) ($listing['languages'] ?? ($defaultLanguage ? [$defaultLanguage] : []))),
                'location' => $listing['location'] ?? null,
                'contact_email' => $listing['contact_email'] ?? null,
                'admin' => filled($listing['admin'] ?? null) ? (string) $listing['admin'] : null,
                'privacy_pledge' => (bool) ($listing['privacy_pledge'] ?? false),
                'show_users' => (bool) ($listing['show_users'] ?? true),
                'show_registration' => (bool) ($listing['show_registration'] ?? true),
                'posts' => array_values(array_map('strval', (array) ($listing['favourite_posts'] ?? []))),
            ],
            'banner' => LandingContentService::banner()
                ?? (is_string($banner) && $banner !== '' && $banner !== 'public/headers/default.jpg' ? url(Storage::url($banner)) : null),
            'posts' => $this->previews(array_map('strval', (array) ($listing['favourite_posts'] ?? []))),
            'testimonials' => $this->testimonials(),
            'options' => [
                'topics' => self::TOPICS,
                'max_topics' => self::MAX_TOPICS,
                'max_languages' => self::MAX_LANGUAGES,
                'min_posts' => self::MIN_POSTS,
                'max_posts' => self::MAX_POSTS,
                'max_testimonials' => self::MAX_TESTIMONIALS,
                'languages' => $this->languages(),
                'countries' => $this->countries(),
                'admins' => $this->admins(),
            ],
            'facts' => [
                'people' => $this->people(),
                'signups' => $this->signups(),
                'rules' => count($this->rules()),
            ],
            'checks' => $checks,
            'eligible' => ! in_array(false, array_column($checks, 'ok'), true),
            'status' => $this->status(),
        ];
    }

    /**
     * @param  array<string, mixed>  $listing
     * @return array<int, array{key: string, label: string, ok: bool, value: string}>
     */
    public function checks(array $listing): array
    {
        $summary = $this->summary($listing);
        $posts = count((array) ($listing['favourite_posts'] ?? []));
        $adminIds = array_column($this->admins(), 'id');
        $signups = $this->signups();
        $limits = $this->limitProblems();

        return [
            ['key' => 'summary', 'label' => 'Summary', 'ok' => mb_strlen($summary) >= 10, 'value' => $summary === '' ? 'Missing' : mb_strlen($summary).' characters'],
            ['key' => 'location', 'label' => 'Country', 'ok' => filled($listing['location'] ?? null), 'value' => (string) ($listing['location'] ?? 'Missing')],
            ['key' => 'contact', 'label' => 'Contact email', 'ok' => filled($listing['contact_email'] ?? null), 'value' => filled($listing['contact_email'] ?? null) ? 'Set' : 'Missing'],
            ['key' => 'admin', 'label' => 'Admin with two-factor', 'ok' => in_array((string) ($listing['admin'] ?? ''), $adminIds, true), 'value' => in_array((string) ($listing['admin'] ?? ''), $adminIds, true) ? 'Set' : 'Missing'],
            ['key' => 'posts', 'label' => 'Featured posts', 'ok' => $posts >= self::MIN_POSTS, 'value' => $posts.' of '.self::MIN_POSTS],
            ['key' => 'pledge', 'label' => 'Privacy pledge', 'ok' => (bool) ($listing['privacy_pledge'] ?? false), 'value' => ($listing['privacy_pledge'] ?? false) ? 'Agreed' : 'Not yet'],
            ['key' => 'signups', 'label' => 'Signups', 'ok' => $signups !== 'closed', 'value' => ['open' => 'Open', 'approval' => 'Open with approval', 'closed' => 'Closed'][$signups]],
            ['key' => 'federation', 'label' => 'Federation', 'ok' => (bool) config_cache('federation.activitypub.enabled'), 'value' => config_cache('federation.activitypub.enabled') ? 'On' : 'Off'],
            ['key' => 'apps', 'label' => 'Apps (OAuth)', 'ok' => $this->oauthEnabled(), 'value' => $this->oauthEnabled() ? 'On' : 'Off'],
            ['key' => 'limits', 'label' => 'Upload limits', 'ok' => $limits === [], 'value' => $limits[0] ?? 'Meet the minimums'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function limitProblems(): array
    {
        $types = array_map('trim', explode(',', (string) config_cache('pixelfed.media_types')));
        $problems = [];

        if (! in_array('image/jpeg', $types, true) || ! in_array('image/png', $types, true)) {
            $problems[] = 'Allow JPEG and PNG';
        }

        if (config_cache('pixelfed.optimize_image') && ! $this->between(config_cache('pixelfed.image_quality'), 75, 100)) {
            $problems[] = 'Image quality from 75 to 100';
        }

        if (! $this->between(config_cache('pixelfed.max_photo_size'), 15000, 100000)) {
            $problems[] = 'Photo size from 15 to 100 MB';
        }

        if (! $this->between(config_cache('pixelfed.max_caption_length'), 500, 10000)) {
            $problems[] = 'Captions of 500 to 10,000 characters';
        }

        if (! $this->between(config_cache('pixelfed.max_altext_length'), 1000, 5000)) {
            $problems[] = 'Alt text of 1,000 to 5,000 characters';
        }

        if (config_cache('pixelfed.enforce_account_limit') && (int) config_cache('pixelfed.max_account_size') < 1000000) {
            $problems[] = 'At least 1 GB of storage per account';
        }

        if (! $this->between(config_cache('pixelfed.max_album_length'), 4, 20)) {
            $problems[] = 'Albums of 4 to 20 photos';
        }

        if (! config_cache('pixelfed.account_deletion')) {
            $problems[] = 'Let people delete their account';
        }

        return $problems;
    }

    private function between(mixed $value, int $min, int $max): bool
    {
        return is_numeric($value) && (int) $value >= $min && (int) $value <= $max;
    }

    /**
     * @return array{state: string, submitted: bool, synced_at: string|null}
     */
    private function status(): array
    {
        $hasKey = (bool) config_cache('pixelfed.directory.submission-key');
        $remote = Cache::remember(self::STATE_KEY, 600, function () {
            try {
                $response = Http::timeout(8)
                    ->acceptJson()
                    ->post(self::DIRECTORY_URL.'/api/v1/directory/check-submission', [
                        'domain' => config('pixelfed.domain.app'),
                    ]);

                return $response->successful() && is_array($response->json()) ? $response->json() : ['unknown' => true];
            } catch (Throwable) {
                return ['unknown' => true];
            }
        });

        $active = (bool) ($remote['active_submission'] ?? false);
        $pending = (bool) ($remote['pending_submission'] ?? false);

        $state = match (true) {
            isset($remote['unknown']) => $hasKey ? 'submitted' : 'not_listed',
            ! $hasKey && $active => 'removing',
            $active && $pending => 'updating',
            $active => 'listed',
            $pending => 'pending',
            default => 'not_listed',
        };

        $synced = config_cache('pixelfed.directory.latest_response');

        return [
            'state' => $state,
            'submitted' => $hasKey,
            'synced_at' => is_string($synced) && strtotime($synced) ? date('c', (int) strtotime($synced)) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $raw = ConfigCache::query()->where('k', 'pixelfed.directory')->value('v');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    private function store(array $listing): void
    {
        ConfigCacheService::put('pixelfed.directory', json_encode($listing, JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    private function summary(array $listing): string
    {
        $summary = $listing['summary'] ?? null;

        if (! filled($summary)) {
            $summary = config_cache('app.short_description');
        }

        return trim(strip_tags((string) $summary));
    }

    /**
     * @return array<int, array{profile_id: string, username: string, body: string}>
     */
    private function storedTestimonials(): array
    {
        $raw = ConfigCache::query()->where('k', 'pixelfed.directory.testimonials')->value('v');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $testimonials
     */
    private function storeTestimonials(array $testimonials): void
    {
        ConfigCacheService::put('pixelfed.directory.testimonials', json_encode(array_values($testimonials), JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function testimonials(): array
    {
        return array_map(function (array $testimonial) {
            $account = filled($testimonial['profile_id'] ?? null) ? AccountService::get($testimonial['profile_id'], true) : null;

            return [
                'profile_id' => (string) ($testimonial['profile_id'] ?? ''),
                'username' => is_array($account) ? ($account['username'] ?? $testimonial['username'] ?? '') : ($testimonial['username'] ?? ''),
                'name' => is_array($account) ? ($account['display_name'] ?? null) : null,
                'emojis' => is_array($account) ? ($account['emojis'] ?? []) : [],
                'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
                'body' => (string) ($testimonial['body'] ?? ''),
            ];
        }, $this->storedTestimonials());
    }

    /**
     * @return Builder<Status>
     */
    private function eligibleQuery()
    {
        return Status::query()
            ->where('local', true)
            ->where('scope', 'public')
            ->whereIn('type', ['photo', 'photo:album'])
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id');
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<int, string>
     */
    private function eligiblePosts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = $this->eligibleQuery()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return array_values(array_filter($ids, fn ($id) => in_array((string) $id, $found, true)));
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function previews(array $ids): array
    {
        $out = [];

        foreach ($ids as $id) {
            $post = StatusService::get($id);
            $media = is_array($post) ? ($post['media_attachments'][0] ?? null) : null;

            if (! is_array($post) || ! isset($post['account']) || ! is_array($media)) {
                continue;
            }

            $out[] = [
                'id' => (string) $id,
                'preview' => $media['preview_url'] ?? $media['url'] ?? null,
                'acct' => $post['account']['acct'] ?? null,
                'likes' => (int) ($post['favourites_count'] ?? 0),
                'url' => $post['url'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array{id: string, username: string, avatar: string|null}>
     */
    private function admins(): array
    {
        return once(function () {
            return User::query()
                ->where('is_admin', true)
                ->where('2fa_enabled', true)
                ->whereNull('status')
                ->orderBy('id')
                ->limit(50)
                ->get(['id', 'username', 'profile_id'])
                ->map(function (User $user) {
                    $account = $user->profile_id ? AccountService::get($user->profile_id, true) : null;

                    return [
                        'id' => (string) $user->id,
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
    private function countries(): array
    {
        return once(fn () => collect((new ISO3166)->all())->pluck('name')->map(fn ($name) => (string) $name)->values()->all());
    }

    /**
     * @return array<int, array{code: string, name: string}>
     */
    private function languages(): array
    {
        return once(function () {
            $codes = [];

            foreach (glob(lang_path('*'), GLOB_ONLYDIR) ?: [] as $dir) {
                $name = basename($dir);
                if ($name === 'vendor' || str_contains($name, '-x-')) {
                    continue;
                }
                $codes[strtolower(explode('-', str_replace('_', '-', $name))[0])] = true;
            }

            $default = $this->defaultLanguage();
            if ($default) {
                $codes[$default] = true;
            }

            $out = [];
            foreach (array_keys($codes) as $code) {
                $name = function_exists('locale_get_display_language') ? locale_get_display_language($code, 'en') : $code;
                $out[] = ['code' => (string) $code, 'name' => is_string($name) && $name !== '' ? $name : (string) $code];
            }

            usort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

            return $out;
        });
    }

    private function defaultLanguage(): ?string
    {
        $locale = (string) config('app.locale');

        return $locale !== '' ? strtolower(explode('-', str_replace('_', '-', $locale))[0]) : null;
    }

    private function people(): int
    {
        return (int) Cache::remember(self::PEOPLE_KEY, 3600, fn () => User::query()->whereNull('status')->count());
    }

    private function signups(): string
    {
        return match (AdminOverviewService::registration()) {
            'open' => 'open',
            'filtered' => 'approval',
            default => 'closed',
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function rules(): array
    {
        $rules = config_cache('app.rules');
        $decoded = is_string($rules) ? json_decode($rules, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function oauthEnabled(): bool
    {
        return (bool) config_cache('pixelfed.oauth_enabled')
            && (file_exists(storage_path('oauth-public.key')) || config_cache('passport.public_key'))
            && (file_exists(storage_path('oauth-private.key')) || config_cache('passport.private_key'));
    }
}
