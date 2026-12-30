<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\Portfolio;
use App\Models\PortfolioItem;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Media\AltTextService;
use App\Services\Media\FocalPoint;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PortfolioService
{
    public const MAX_ITEMS = 200;

    public const MAX_GALLERIES = 10;

    public const PAGE_SIZE = 24;

    public const SECTION_SIZE = 6;

    public const TITLE_LIMIT = 60;

    public const TAGLINE_LIMIT = 160;

    public const STATEMENT_LIMIT = 5000;

    public const CV_LIMIT = 10000;

    public const CV_LABEL_LIMIT = 24;

    public const CV_LABEL = 'CV';

    public const TEMPLATES = ['gallery', 'editorial', 'darkroom', 'index'];

    public const LAYOUTS = ['grid', 'masonry', 'rows', 'slideshow'];

    public const SHAPES = ['square', 'portrait', 'original'];

    public const SPACINGS = ['none', 'small', 'large'];

    public const THEMES = ['light', 'dark', 'custom'];

    public const FONTS = ['sans', 'serif', 'mono'];

    public const SOURCES = ['recent', 'curated'];

    public const SENSITIVE_MODES = ['hide', 'blur'];

    public const COLUMNS = [2, 3, 4];

    public const COLUMN_TOGGLES = [
        'show_avatar' => 'show_avatar',
        'show_bio' => 'show_bio',
        'show_captions' => 'show_captions',
        'show_license' => 'show_license',
        'show_location' => 'show_location',
        'show_date' => 'show_timestamp',
        'show_link' => 'show_link',
    ];

    public const META_TOGGLES = [
        'show_profile_button',
        'show_website',
        'rss_enabled',
        'show_rss_button',
    ];

    public const THEME_COLORS = [
        'light' => ['background' => '#ffffff', 'text' => '#111113', 'accent' => '#0066cc'],
        'dark' => ['background' => '#0b0b0c', 'text' => '#f5f5f7', 'accent' => '#4da3ff'],
    ];

    public const CUSTOM_COLORS = ['background' => '#1f2a24', 'text' => '#eef2ea', 'accent' => '#c8a96a'];

    private const string VERSION_KEY = 'pf:portfolio:version:';

    private const string LINK_KEY = 'pf:portfolio:link:';

    private const int CACHE_TTL = 300;

    public static function basePath(): string
    {
        $path = trim((string) config('portfolio.path'), '/');

        return $path === '' ? '' : '/'.$path;
    }

    public static function origin(): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.config('portfolio.domain');
    }

    public static function baseUrl(): string
    {
        return self::origin().self::basePath();
    }

    public static function url(string $username, string $suffix = ''): string
    {
        return self::baseUrl().'/'.$username.$suffix;
    }

    public static function rssUrl(string $username): string
    {
        return rtrim((string) config('app.url'), '/').'/account/portfolio/'.$username.'.rss';
    }

    public static function settingsUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/settings/portfolio';
    }

    public static function usesSeparateDomain(): bool
    {
        return (string) config('portfolio.domain') !== (string) config('pixelfed.domain.app');
    }

    public static function forUser(User $user): Portfolio
    {
        $portfolio = Portfolio::firstOrCreate(
            ['profile_id' => $user->profile_id],
            ['active' => false]
        );

        if ($portfolio->wasRecentlyCreated) {
            $portfolio->refresh();
        }

        if (! $portfolio->user_id) {
            $portfolio->user_id = $user->id;
            $portfolio->save();
        }

        return $portfolio;
    }

    public static function resolve(string $username): ?array
    {
        $profile = Profile::whereNull('domain')->whereUsername($username)->first();

        if (! $profile || $profile->status !== null || $profile->is_private || SensitiveProfileService::has($profile->id)) {
            return null;
        }

        $user = User::whereProfileId($profile->id)->first();

        if (! $user || $user->status !== null) {
            return null;
        }

        $portfolio = Portfolio::whereProfileId($profile->id)->first();

        if (! $portfolio || ! $portfolio->active) {
            return null;
        }

        $account = AccountService::get($profile->id, true);

        if (! $account || ! empty($account['locked'])) {
            return null;
        }

        return [
            'profile' => $profile,
            'account' => $account,
            'portfolio' => $portfolio,
        ];
    }

    public static function forgetLink(int $profileId): void
    {
        Cache::forget(self::LINK_KEY.$profileId);
    }

    public static function link(int $profileId): ?string
    {
        $url = Cache::remember(self::LINK_KEY.$profileId, 3600, function () use ($profileId) {
            $account = AccountService::get($profileId, true);

            if (! $account || empty($account['username'])) {
                return '';
            }

            $resolved = self::resolve((string) $account['username']);

            return $resolved ? self::url((string) $account['username']) : '';
        });

        return $url ?: null;
    }

    public static function settings(Portfolio $portfolio): array
    {
        $meta = is_array($portfolio->metadata) ? $portfolio->metadata : [];
        $layout = $portfolio->profile_layout === 'album' ? 'slideshow' : $portfolio->profile_layout;
        $theme = self::pick($meta['theme'] ?? $meta['color_scheme'] ?? null, self::THEMES, 'light');
        $stored = is_array($meta['custom_colors'] ?? null) ? $meta['custom_colors'] : [];

        $custom = [
            'background' => self::color($stored['background'] ?? $meta['background_color'] ?? null, self::CUSTOM_COLORS['background']),
            'text' => self::color($stored['text'] ?? $meta['text_color'] ?? null, self::CUSTOM_COLORS['text']),
            'accent' => self::color($stored['accent'] ?? null, self::CUSTOM_COLORS['accent']),
        ];

        $columns = (int) ($meta['columns'] ?? 3);
        $rss = (bool) ($meta['rss_enabled'] ?? false);

        return [
            'active' => (bool) $portfolio->active,
            'template' => self::pick($meta['template'] ?? null, self::TEMPLATES, 'gallery'),
            'layout' => self::pick($layout, self::LAYOUTS, 'grid'),
            'columns' => in_array($columns, self::COLUMNS, true) ? $columns : 3,
            'shape' => self::pick($meta['shape'] ?? null, self::SHAPES, 'square'),
            'spacing' => self::pick($meta['spacing'] ?? null, self::SPACINGS, 'small'),
            'theme' => $theme,
            'colors' => self::THEME_COLORS[$theme] ?? $custom,
            'custom_colors' => $custom,
            'font' => self::pick($meta['font'] ?? null, self::FONTS, 'sans'),
            'title' => self::text($meta['title'] ?? null, self::TITLE_LIMIT),
            'tagline' => self::text($meta['tagline'] ?? null, self::TAGLINE_LIMIT),
            'statement' => self::longText($meta['statement'] ?? null, self::STATEMENT_LIMIT),
            'cv' => self::longText($meta['cv'] ?? null, self::CV_LIMIT),
            'cv_label' => self::text($meta['cv_label'] ?? null, self::CV_LABEL_LIMIT),
            'cover_status_id' => self::id($meta['cover_status_id'] ?? null),
            'source' => $portfolio->profile_source === 'custom' ? 'curated' : 'recent',
            'galleries' => self::ids($meta['galleries'] ?? []),
            'sensitive' => self::pick($meta['sensitive'] ?? null, self::SENSITIVE_MODES, 'hide'),
            'show_avatar' => (bool) ($portfolio->show_avatar ?? true),
            'show_bio' => (bool) ($portfolio->show_bio ?? true),
            'show_captions' => (bool) ($portfolio->show_captions ?? true),
            'show_license' => (bool) ($portfolio->show_license ?? true),
            'show_location' => (bool) ($portfolio->show_location ?? true),
            'show_date' => (bool) ($portfolio->show_timestamp ?? true),
            'show_link' => (bool) ($portfolio->show_link ?? true),
            'show_profile_button' => (bool) ($meta['show_profile_button'] ?? true),
            'show_website' => (bool) ($meta['show_website'] ?? true),
            'rss_enabled' => $rss,
            'show_rss_button' => $rss && (bool) ($meta['show_rss_button'] ?? false),
        ];
    }

    public static function update(Portfolio $portfolio, array $input): void
    {
        $meta = is_array($portfolio->metadata) ? $portfolio->metadata : [];

        foreach (self::COLUMN_TOGGLES as $key => $column) {
            if (array_key_exists($key, $input)) {
                $portfolio->{$column} = (bool) $input[$key];
            }
        }

        if (array_key_exists('active', $input)) {
            $portfolio->active = (bool) $input['active'];
        }

        if (array_key_exists('layout', $input)) {
            $portfolio->profile_layout = (string) $input['layout'];
        }

        if (array_key_exists('source', $input)) {
            $portfolio->profile_source = $input['source'] === 'curated' ? 'custom' : 'recent';
        }

        foreach (['template', 'shape', 'spacing', 'theme', 'font', 'sensitive'] as $key) {
            if (array_key_exists($key, $input)) {
                $meta[$key] = (string) $input[$key];
            }
        }

        foreach (self::META_TOGGLES as $key) {
            if (array_key_exists($key, $input)) {
                $meta[$key] = (bool) $input[$key];
            }
        }

        if (array_key_exists('columns', $input)) {
            $meta['columns'] = (int) $input['columns'];
        }

        foreach (['title' => self::TITLE_LIMIT, 'tagline' => self::TAGLINE_LIMIT, 'cv_label' => self::CV_LABEL_LIMIT] as $key => $limit) {
            if (array_key_exists($key, $input)) {
                $meta[$key] = self::text($input[$key], $limit);
            }
        }

        foreach (['statement' => self::STATEMENT_LIMIT, 'cv' => self::CV_LIMIT] as $key => $limit) {
            if (array_key_exists($key, $input)) {
                $meta[$key] = self::longText($input[$key], $limit);
            }
        }

        if (array_key_exists('custom_colors', $input) && is_array($input['custom_colors'])) {
            $current = self::settings($portfolio)['custom_colors'];
            foreach (array_keys(self::CUSTOM_COLORS) as $key) {
                $current[$key] = self::color($input['custom_colors'][$key] ?? null, $current[$key]);
            }
            $meta['custom_colors'] = $current;
        }

        if (array_key_exists('cover_status_id', $input)) {
            $meta['cover_status_id'] = self::id($input['cover_status_id']);
        }

        if (array_key_exists('galleries', $input)) {
            $meta['galleries'] = self::ids($input['galleries']);
        }

        unset($meta['color_scheme'], $meta['background_color'], $meta['text_color'], $meta['feed_order'], $meta['posts']);
        $meta['v'] = 2;

        $portfolio->metadata = $meta;
        $portfolio->save();

        self::flush($portfolio);
    }

    public static function flush(Portfolio $portfolio): void
    {
        Cache::forever(self::VERSION_KEY.$portfolio->id, self::version($portfolio) + 1);
        Cache::forget(self::LINK_KEY.$portfolio->profile_id);
    }

    public static function validGalleryIds(int $profileId, array $ids): array
    {
        $ids = array_slice(self::ids($ids), 0, self::MAX_GALLERIES);

        if (! $ids) {
            return [];
        }

        $valid = Collection::whereProfileId($profileId)
            ->whereIn('id', $ids)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return array_values(array_filter($ids, fn ($id) => in_array($id, $valid, true)));
    }

    public static function validStatusIds(int $profileId, array $ids, bool $requireImage = false): array
    {
        $ids = self::ids($ids);

        if (! $ids) {
            return [];
        }

        $valid = self::filters(DB::table('statuses'), $profileId, false)
            ->whereIn('statuses.id', $ids)
            ->pluck('statuses.id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $ids = array_values(array_filter($ids, fn ($id) => in_array($id, $valid, true)));

        if (! $requireImage) {
            return $ids;
        }

        return array_values(array_filter($ids, function ($id) {
            $status = StatusService::get($id, true);

            return is_array($status) && self::firstImage($status) !== null;
        }));
    }

    public static function setItems(Portfolio $portfolio, array $ids): void
    {
        DB::transaction(function () use ($portfolio, $ids) {
            PortfolioItem::where('portfolio_id', $portfolio->id)->delete();

            $now = now();
            $rows = [];

            foreach (array_values($ids) as $position => $id) {
                $rows[] = [
                    'portfolio_id' => $portfolio->id,
                    'status_id' => $id,
                    'position' => $position,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                PortfolioItem::insert($chunk);
            }
        });

        self::flush($portfolio);
    }

    public static function items(Portfolio $portfolio): array
    {
        $ids = PortfolioItem::where('portfolio_id', $portfolio->id)
            ->orderBy('position')
            ->limit(self::MAX_ITEMS)
            ->pluck('status_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $settings = self::settings($portfolio);

        return self::hydrate($ids, (int) $portfolio->profile_id, array_merge($settings, ['sensitive' => 'blur']), true);
    }

    public static function findGallery(Portfolio $portfolio, array $settings, string $id): ?Collection
    {
        if (! in_array($id, $settings['galleries'], true)) {
            return null;
        }

        return Collection::whereProfileId($portfolio->profile_id)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->find($id);
    }

    public static function galleries(Portfolio $portfolio, array $settings, bool $withPosts = false, bool $preview = false): array
    {
        $ids = $settings['galleries'];

        if (! $ids) {
            return [];
        }

        $collections = Collection::whereProfileId($portfolio->profile_id)
            ->whereIn('id', $ids)
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->get()
            ->keyBy(fn (Collection $collection) => (string) $collection->id);

        return collect($ids)
            ->map(fn ($id) => $collections->get($id))
            ->filter()
            ->map(function (Collection $collection) use ($portfolio, $settings, $withPosts, $preview) {
                $page = self::posts($portfolio, $settings, $collection, null, $withPosts ? self::SECTION_SIZE : 1, $preview);
                $first = $page['data'][0]['media'][0] ?? null;

                $res = [
                    'id' => (string) $collection->id,
                    'title' => $collection->title ?: 'Untitled',
                    'description' => $collection->description,
                    'cover' => $first ? [
                        'url' => $first['url'],
                        'preview_url' => $first['preview_url'],
                        'blurhash' => $first['blurhash'],
                        'focus' => $first['focus'] ?? null,
                    ] : null,
                ];

                if ($withPosts) {
                    $res['posts'] = $page['data'];
                }

                return $res;
            })
            ->values()
            ->all();
    }

    public static function posts(
        Portfolio $portfolio,
        array $settings,
        ?Collection $gallery = null,
        ?string $cursor = null,
        int $limit = self::PAGE_SIZE,
        bool $preview = false
    ): array {
        $page = self::pageIds($portfolio, $settings, $gallery, $cursor, $limit);

        return [
            'data' => self::hydrate($page['ids'], (int) $portfolio->profile_id, $settings, $preview),
            'next_cursor' => $page['next'],
        ];
    }

    public static function post(Portfolio $portfolio, array $settings, string $statusId, ?Collection $gallery = null): ?array
    {
        $status = StatusService::get($statusId, true);

        if (! self::eligible($status, (int) $portfolio->profile_id, $settings['sensitive'] === 'hide')) {
            return null;
        }

        [$previous, $next] = self::neighbors($portfolio, $settings, $statusId, $gallery);

        return [
            'gallery' => $gallery ? (string) $gallery->id : null,
            'post' => self::toPost($status, $settings),
            'previous_id' => $previous,
            'next_id' => $next,
        ];
    }

    public static function cover(Portfolio $portfolio, array $settings): ?array
    {
        $id = $settings['cover_status_id'];

        if (! $id) {
            return null;
        }

        $status = StatusService::get($id, true);

        if (! self::eligible($status, (int) $portfolio->profile_id, true)) {
            return null;
        }

        $media = self::firstImage($status);

        return $media ? [
            'status_id' => (string) $status['id'],
            'url' => $media['url'],
            'blurhash' => $media['blurhash'] ?? null,
            'focus' => FocalPoint::fromPayload($media),
        ] : null;
    }

    public static function payload(Portfolio $portfolio, array $account, array $settings, bool $preview = false): array
    {
        $username = (string) $account['username'];

        return [
            'base' => self::basePath().'/',
            'account' => self::account($account, $preview ? self::revealAll($settings) : $settings),
            'settings' => self::publicSettings($settings),
            'galleries' => self::galleries($portfolio, $settings, $preview || $settings['template'] === 'editorial', $preview),
            'cover' => self::cover($portfolio, $settings),
            'urls' => [
                'portfolio' => self::url($username),
                'profile' => $account['url'] ?? null,
                'rss' => $settings['rss_enabled'] ? self::rssUrl($username) : null,
                'app' => rtrim((string) config('app.url'), '/'),
            ],
        ];
    }

    public static function bootstrap(array $resolved, ?string $galleryId = null, ?string $postId = null): ?array
    {
        $portfolio = $resolved['portfolio'];
        $settings = self::settings($portfolio);
        $gallery = null;

        if ($galleryId !== null) {
            $gallery = self::findGallery($portfolio, $settings, $galleryId);

            if (! $gallery) {
                return null;
            }
        }

        $payload = self::payload($portfolio, $resolved['account'], $settings);

        if ($postId !== null) {
            $post = self::post($portfolio, $settings, $postId, $gallery);

            if (! $post) {
                return null;
            }

            $payload['post'] = $post;

            return $payload;
        }

        $payload['feed'] = array_merge(
            ['gallery' => $gallery ? (string) $gallery->id : null],
            self::posts($portfolio, $settings, $gallery)
        );

        return $payload;
    }

    public static function cvLabel(array $settings): string
    {
        return ($settings['cv_label'] ?? null) ?: self::CV_LABEL;
    }

    public static function publicSettings(array $settings): array
    {
        $res = $settings;
        unset($res['active'], $res['custom_colors'], $res['cover_status_id'], $res['galleries']);

        return $res;
    }

    public static function revealAll(array $settings): array
    {
        foreach (array_merge(array_keys(self::COLUMN_TOGGLES), ['show_website']) as $key) {
            $settings[$key] = true;
        }

        return $settings;
    }

    public static function account(array $account, array $settings): array
    {
        $bio = self::plain($account['note_text'] ?? '');

        return [
            'id' => (string) $account['id'],
            'username' => (string) $account['username'],
            'handle' => '@'.$account['username'].'@'.config('pixelfed.domain.app'),
            'display_name' => self::plain($account['display_name'] ?? '') ?: (string) $account['username'],
            'emojis' => self::emojis($account['emojis'] ?? []),
            'avatar' => $settings['show_avatar'] ? ($account['avatar'] ?? null) : null,
            'bio' => $settings['show_bio'] && $bio !== '' ? $bio : null,
            'website' => $settings['show_website'] && ! empty($account['website']) ? (string) $account['website'] : null,
            'url' => $account['url'] ?? null,
        ];
    }

    public static function hydrate(array $ids, int $profileId, array $settings, bool $preview = false): array
    {
        $hide = $settings['sensitive'] === 'hide';
        $display = $preview ? self::revealAll($settings) : $settings;

        return collect($ids)
            ->map(fn ($id) => StatusService::get($id, true))
            ->filter(fn ($status) => self::eligible($status, $profileId, $hide))
            ->map(fn (array $status) => self::toPost($status, $display))
            ->values()
            ->all();
    }

    public static function eligible($status, int $profileId, bool $hideSensitive): bool
    {
        return is_array($status)
            && (int) ($status['account']['id'] ?? 0) === $profileId
            && ($status['visibility'] ?? null) === 'public'
            && empty($status['reblog'])
            && empty($status['in_reply_to_id'])
            && ! empty($status['media_attachments'])
            && in_array($status['pf_type'] ?? null, CollectionService::COLLECTIBLE_TYPES, true)
            && ! ($hideSensitive && ! empty($status['sensitive']))
            && ! LocalOnlyService::status($status);
    }

    public static function toPost(array $status, array $settings): array
    {
        $media = collect($status['media_attachments'])
            ->filter(fn ($item) => in_array($item['type'] ?? null, ['image', 'video', 'gifv'], true))
            ->map(fn ($item) => [
                'id' => (string) $item['id'],
                'type' => ($item['type'] ?? 'image') === 'image' ? 'image' : 'video',
                'url' => $item['url'],
                'preview_url' => $item['preview_url'] ?? $item['url'],
                'blurhash' => $item['blurhash'] ?? null,
                'focus' => FocalPoint::fromPayload($item),
                'width' => $item['meta']['original']['width'] ?? null,
                'height' => $item['meta']['original']['height'] ?? null,
                'description' => AltTextService::clean($item['description'] ?? null),
            ])
            ->values()
            ->all();

        $place = is_array($status['place'] ?? null) ? $status['place'] : null;
        $license = $status['media_attachments'][0]['license'] ?? null;
        $caption = self::plain($status['content_text'] ?? '');
        $sensitive = ! empty($status['sensitive']);

        return [
            'id' => (string) $status['id'],
            'url' => $settings['show_link'] ? ($status['url'] ?? null) : null,
            'created_at' => $settings['show_date'] ? ($status['created_at'] ?? null) : null,
            'caption' => $settings['show_captions'] && $caption !== '' ? $caption : null,
            'sensitive' => $sensitive,
            'spoiler_text' => $sensitive ? (self::plain($status['spoiler_text'] ?? '') ?: null) : null,
            'emojis' => self::emojis($status['emojis'] ?? []),
            'place' => $settings['show_location'] && $place && ! empty($place['name']) ? [
                'name' => (string) $place['name'],
                'country' => $place['country'] ?? null,
            ] : null,
            'license' => $settings['show_license'] && is_array($license) ? [
                'title' => (string) ($license['title'] ?? ''),
                'url' => $license['url'] ?? null,
            ] : null,
            'media' => $media,
        ];
    }

    protected static function pageIds(Portfolio $portfolio, array $settings, ?Collection $gallery, ?string $cursor, int $limit): array
    {
        $profileId = (int) $portfolio->profile_id;
        $hide = $settings['sensitive'] === 'hide';
        $key = 'pf:portfolio:page:'.$portfolio->id.':'.self::version($portfolio).':'.md5(json_encode([
            $gallery?->id,
            $settings['source'],
            $hide,
            $cursor,
            $limit,
        ]));

        return Cache::remember($key, self::CACHE_TTL, function () use ($portfolio, $settings, $gallery, $cursor, $limit, $profileId, $hide) {
            if ($gallery) {
                $offset = max(0, (int) $cursor);
                $ids = self::galleryQuery($gallery, $profileId, $hide)
                    ->offset($offset)
                    ->limit($limit + 1)
                    ->pluck('statuses.id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                return [
                    'ids' => array_slice($ids, 0, $limit),
                    'next' => count($ids) > $limit ? (string) ($offset + $limit) : null,
                ];
            }

            if ($settings['source'] === 'curated') {
                $rows = self::curatedQuery($portfolio, $profileId, $hide)
                    ->when($cursor !== null, fn (Builder $query) => $query->where('portfolio_items.position', '>', (int) $cursor))
                    ->limit($limit + 1)
                    ->get(['statuses.id as id', 'portfolio_items.position as position']);

                $more = $rows->count() > $limit;
                $rows = $rows->take($limit);

                return [
                    'ids' => $rows->map(fn ($row) => (string) $row->id)->values()->all(),
                    'next' => $more ? (string) $rows->last()->position : null,
                ];
            }

            $ids = self::filters(DB::table('statuses'), $profileId, $hide)
                ->when($cursor !== null, fn (Builder $query) => $query->where('statuses.id', '<', $cursor))
                ->orderByDesc('statuses.id')
                ->limit($limit + 1)
                ->pluck('statuses.id')
                ->map(fn ($id) => (string) $id)
                ->all();

            $page = array_slice($ids, 0, $limit);

            return [
                'ids' => $page,
                'next' => count($ids) > $limit ? (string) end($page) : null,
            ];
        });
    }

    protected static function neighbors(Portfolio $portfolio, array $settings, string $statusId, ?Collection $gallery): array
    {
        $profileId = (int) $portfolio->profile_id;
        $hide = $settings['sensitive'] === 'hide';

        if ($gallery || $settings['source'] === 'curated') {
            $key = 'pf:portfolio:context:'.$portfolio->id.':'.self::version($portfolio).':'.md5(json_encode([$gallery?->id, $hide]));

            $ids = Cache::remember($key, self::CACHE_TTL, function () use ($portfolio, $gallery, $profileId, $hide) {
                $query = $gallery
                    ? self::galleryQuery($gallery, $profileId, $hide)->limit(CollectionService::MAX_ITEMS_CEILING)
                    : self::curatedQuery($portfolio, $profileId, $hide)->limit(self::MAX_ITEMS);

                return $query->pluck('statuses.id')->map(fn ($id) => (string) $id)->all();
            });

            $index = array_search($statusId, $ids, true);

            if ($index === false) {
                return [null, null];
            }

            return [$ids[$index - 1] ?? null, $ids[$index + 1] ?? null];
        }

        $newer = self::filters(DB::table('statuses'), $profileId, $hide)
            ->where('statuses.id', '>', $statusId)
            ->orderBy('statuses.id')
            ->value('statuses.id');

        $older = self::filters(DB::table('statuses'), $profileId, $hide)
            ->where('statuses.id', '<', $statusId)
            ->orderByDesc('statuses.id')
            ->value('statuses.id');

        return [$newer ? (string) $newer : null, $older ? (string) $older : null];
    }

    protected static function galleryQuery(Collection $gallery, int $profileId, bool $hide): Builder
    {
        $direction = CollectionService::normalizeSort($gallery->sort) === Collection::SORT_RECENT ? 'desc' : 'asc';

        return self::filters(
            DB::table('collection_items')->join('statuses', 'statuses.id', '=', 'collection_items.object_id'),
            $profileId,
            $hide
        )
            ->where('collection_items.collection_id', $gallery->id)
            ->whereIn('collection_items.object_type', ['App\Status', Status::class])
            ->orderBy('collection_items.order', $direction)
            ->orderBy('collection_items.id', $direction);
    }

    protected static function curatedQuery(Portfolio $portfolio, int $profileId, bool $hide): Builder
    {
        return self::filters(
            DB::table('portfolio_items')->join('statuses', 'statuses.id', '=', 'portfolio_items.status_id'),
            $profileId,
            $hide
        )
            ->where('portfolio_items.portfolio_id', $portfolio->id)
            ->orderBy('portfolio_items.position');
    }

    protected static function filters(Builder $query, int $profileId, bool $hideSensitive): Builder
    {
        return $query
            ->where('statuses.profile_id', $profileId)
            ->whereNull('statuses.deleted_at')
            ->whereNull('statuses.reblog_of_id')
            ->whereNull('statuses.in_reply_to_id')
            ->where('statuses.scope', 'public')
            ->where('statuses.local_only', false)
            ->whereIn('statuses.type', CollectionService::COLLECTIBLE_TYPES)
            ->when($hideSensitive, fn (Builder $q) => $q->where('statuses.is_nsfw', false));
    }

    protected static function firstImage(array $status): ?array
    {
        foreach ($status['media_attachments'] ?? [] as $media) {
            if (($media['type'] ?? null) === 'image') {
                return $media;
            }
        }

        return null;
    }

    protected static function version(Portfolio $portfolio): int
    {
        return (int) Cache::get(self::VERSION_KEY.$portfolio->id, 0);
    }

    protected static function pick($value, array $allowed, string $fallback): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
    }

    protected static function color($value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : $fallback;
    }

    protected static function text($value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }

    protected static function longText($value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{Cc}\n\t]/u', '', $value) ?? '';
        $value = preg_replace('/[ \t]+$/m', '', $value) ?? '';
        $value = trim(preg_replace("/\n{3,}/", "\n\n", $value) ?? '');

        return $value === '' ? null : rtrim(mb_substr($value, 0, $limit));
    }

    /**
     * @return array<int, array{shortcode: string, url: string}>
     */
    protected static function emojis($value): array
    {
        return collect(is_array($value) ? $value : [])
            ->filter(fn ($emoji) => is_array($emoji) && is_string($emoji['shortcode'] ?? null) && is_string($emoji['url'] ?? null))
            ->map(fn (array $emoji) => ['shortcode' => $emoji['shortcode'], 'url' => $emoji['url']])
            ->values()
            ->all();
    }

    protected static function plain($value): string
    {
        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    protected static function id($value): ?string
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (string) $value : null;
    }

    protected static function ids($values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $ids = [];

        foreach ($values as $value) {
            $id = self::id($value);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
