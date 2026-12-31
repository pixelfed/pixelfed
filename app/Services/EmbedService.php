<?php

namespace App\Services;

use App\Models\AccountInterstitial;
use App\Models\Profile;
use App\Models\Status;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class EmbedService
{
    public const array POST_TYPES = ['photo', 'photo:album', 'photo:video:album', 'video', 'video:album'];

    public const array GRID_SIZES = [6, 9, 12];

    public const int DEFAULT_GRID = 9;

    public const int WIDTH = 400;

    public const int MIN_WIDTH = 280;

    public const int MAX_WIDTH = 540;

    public const int CACHE_SECONDS = 300;

    public const string THEME_AUTO = 'auto';

    public const array THEMES = ['auto', 'light', 'dark'];

    private const string TILES_KEY = 'profile:embed:';

    private const string PROFILE_KEY = 'pf:embed:profile-id:';

    private const string MODERATED_KEY = 'pf:embed:moderated:';

    private const float TALLEST = 0.8;

    private const float WIDEST = 1.91;

    public static function postsEnabled(): bool
    {
        return (bool) config_cache('instance.embed.post') && ! PublicContentService::restricted();
    }

    public static function profilesEnabled(): bool
    {
        return (bool) config_cache('instance.embed.profile') && ! PublicContentService::restricted();
    }

    public static function limit(Request $request): Limit
    {
        return Limit::perMinute(max(1, (int) config('instance.embed.per_minute', 120)))
            ->by('embed:'.self::rateKey($request->ip()));
    }

    public static function rateKey(?string $ip): string
    {
        $bin = is_string($ip) && $ip !== '' ? @inet_pton($ip) : false;

        if ($bin === false) {
            return 'ip:'.(string) $ip;
        }

        if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10)."\xff\xff")) {
            $bin = substr($bin, 12);
        }

        return strlen($bin) === 16 ? 'v6:'.bin2hex(substr($bin, 0, 8)) : 'v4:'.inet_ntop($bin);
    }

    public static function isId(mixed $id): bool
    {
        return (is_int($id) && $id > 0) || (is_string($id) && preg_match('/^[1-9]\d{0,19}$/', $id) === 1);
    }

    public static function post(mixed $id, ?string $username = null): ?array
    {
        if (! self::postsEnabled() || ! self::isId($id)) {
            return null;
        }

        $id = (string) $id;

        if (! Cache::has(StatusService::key($id)) && ! Status::query()->whereKey($id)->where('scope', 'public')->exists()) {
            return null;
        }

        $status = StatusService::get($id);

        if (! is_array($status) || ! self::postAllowed($status)) {
            return null;
        }

        if ($username !== null && strcasecmp((string) $status['account']['username'], $username) !== 0) {
            return null;
        }

        return self::allowed((int) $status['account']['id']) ? $status : null;
    }

    public static function profile(string $username): ?array
    {
        if (! self::profilesEnabled() || strlen($username) < 1 || strlen($username) > 30 || ! preg_match('/^[\w.\-]+$/', $username)) {
            return null;
        }

        $key = self::PROFILE_KEY.strtolower($username);
        $id = Cache::get($key);

        if ($id === null) {
            $id = Profile::query()
                ->whereNull(['domain', 'status'])
                ->whereUsername($username)
                ->value('id');

            if ($id) {
                Cache::put($key, (int) $id, 900);
            }
        }

        return $id ? self::profileById((int) $id) : null;
    }

    public static function profileById(int $id): ?array
    {
        if (! self::profilesEnabled() || ! self::allowed($id)) {
            return null;
        }

        return AccountService::get($id, true);
    }

    public static function allowed(int $profileId): bool
    {
        $account = AccountService::get($profileId, true);

        if (! is_array($account) || ($account['locked'] ?? true) || ! ($account['local'] ?? false) || isset($account['moved']['id'])) {
            return false;
        }

        return AccountService::canEmbed($profileId)
            && ! self::flaggedAsSpam($profileId)
            && ! SensitiveProfileService::has($profileId)
            && ! self::moderated($profileId);
    }

    public static function moderated(int $profileId): bool
    {
        if (in_array($profileId, AdminShadowFilterService::getHideEmbedsList(), true)) {
            return true;
        }

        return (bool) Cache::remember(self::MODERATED_KEY.$profileId, 900, function () use ($profileId) {
            $profile = Profile::query()->whereKey($profileId)->first(['id', 'unlisted', 'cw']);

            return ! $profile || (bool) $profile->unlisted || (bool) $profile->cw;
        });
    }

    public static function forgetModeration(int $profileId): void
    {
        Cache::forget(self::MODERATED_KEY.$profileId);
    }

    public static function flaggedAsSpam(int $profileId): bool
    {
        return (bool) Cache::remember('profile:ai-check:spam-login:'.$profileId, 3600, function () use ($profileId) {
            $userId = Profile::query()->whereKey($profileId)->value('user_id');

            return $userId && AccountInterstitial::query()->where('user_id', $userId)->where('is_spam', 1)->exists();
        });
    }

    public static function postAllowed(array $status): bool
    {
        return isset($status['id'], $status['account']['id'], $status['account']['username'])
            && ($status['local'] ?? false)
            && ($status['visibility'] ?? null) === 'public'
            && ! ($status['sensitive'] ?? false)
            && empty($status['reblog'])
            && empty($status['in_reply_to_id'])
            && in_array($status['pf_type'] ?? null, self::POST_TYPES, true)
            && ! empty($status['media_attachments'])
            && ! LocalOnlyService::status($status);
    }

    public static function tiles(int $profileId, int $count): array
    {
        $tiles = Cache::remember(self::TILES_KEY.$profileId, 600, function () use ($profileId) {
            $limit = max(self::GRID_SIZES);
            $ids = Status::query()
                ->where('profile_id', $profileId)
                ->whereIn('type', self::POST_TYPES)
                ->where('scope', 'public')
                ->where('is_nsfw', false)
                ->where('local_only', false)
                ->whereNull(['reblog_of_id', 'in_reply_to_id', 'uri'])
                ->orderByDesc('id')
                ->limit($limit * 2)
                ->pluck('id');
            $out = [];

            foreach ($ids as $id) {
                $status = StatusService::get($id);

                if (! is_array($status) || ! self::postAllowed($status)) {
                    continue;
                }

                $media = $status['media_attachments'][0];
                $image = $media['preview_url'] ?? $media['url'] ?? null;

                if (! is_string($image) || $image === '') {
                    continue;
                }

                $out[] = [
                    'url' => (string) $status['url'],
                    'image' => $image,
                    'alt' => is_string($media['description'] ?? null) ? $media['description'] : null,
                    'kind' => (string) $status['pf_type'],
                ];

                if (count($out) >= $limit) {
                    break;
                }
            }

            return $out;
        });

        return array_slice($tiles, 0, $count);
    }

    public static function gridSize(mixed $value): int
    {
        return in_array((int) $value, self::GRID_SIZES, true) ? (int) $value : self::DEFAULT_GRID;
    }

    public static function theme(mixed $theme, mixed $legacy = null): string
    {
        foreach ([$theme, $legacy] as $value) {
            if (is_string($value) && in_array($value, self::THEMES, true)) {
                return $value;
            }
        }

        return self::THEME_AUTO;
    }

    public static function width(mixed $max): int
    {
        $max = is_numeric($max) ? (int) $max : 0;

        return $max > 0 ? max(self::MIN_WIDTH, min($max, self::WIDTH)) : self::WIDTH;
    }

    public static function ratio(array $status): float
    {
        $media = $status['media_attachments'][0] ?? [];
        $width = (int) data_get($media, 'meta.original.width');
        $height = (int) data_get($media, 'meta.original.height');
        $ratio = $width > 0 && $height > 0 ? $width / $height : 1.0;

        return round(max(self::TALLEST, min(self::WIDEST, $ratio)), 4);
    }

    public static function postHeight(array $status, int $width, bool $caption = true, bool $compact = false): int
    {
        $media = (int) ceil(($width - 2) / self::ratio($status));
        $chrome = $compact ? 106 : 142 + ($caption && trim((string) ($status['content_text'] ?? '')) !== '' ? 45 : 0);

        return $media + $chrome;
    }

    public static function profileHeight(int $width, int $tiles): int
    {
        $rows = (int) ceil(max(1, $tiles) / 3);

        return 245 + (int) ceil($rows * ($width - 6) / 3) + ($rows - 1) * 2;
    }

    public static function postEmbedUrl(array $status, array $query = []): string
    {
        $url = url('/p/'.$status['account']['username'].'/'.$status['id'].'/embed');

        return $query ? $url.'?'.http_build_query($query) : $url;
    }

    public static function profileEmbedUrl(array $account, array $query = []): string
    {
        $url = url('/'.$account['username'].'/embed');

        return $query ? $url.'?'.http_build_query($query) : $url;
    }

    public static function oembedUrl(string $url): string
    {
        return url('/api/oembed').'?'.http_build_query(['url' => $url]);
    }

    public static function oembed(string $url, mixed $maxWidth = null, mixed $maxHeight = null): ?array
    {
        $target = self::resolve($url);

        if (! $target) {
            return null;
        }

        $width = self::width($maxWidth);
        $provider = (string) (config_cache('app.name') ?: 'Pixelfed');

        if ($target['kind'] === 'post') {
            $status = $target['status'];
            $account = $status['account'];
            $height = self::postHeight($status, $width);
            $media = $status['media_attachments'][0];
            $thumb = $media['preview_url'] ?? $media['url'] ?? null;
            $title = WebUiMeta::postTitle($status);
            $src = self::postEmbedUrl($status);
            $label = (in_array($status['pf_type'], ['video', 'video:album'], true) ? 'Video' : 'Photo').' by @'.$account['username'].' on '.$provider;
        } else {
            $account = $target['account'];
            $height = self::profileHeight($width, count(self::tiles((int) $account['id'], self::DEFAULT_GRID)));
            $thumb = $account['avatar'] ?? null;
            $title = WebUiMeta::profileTitle($account);
            $src = self::profileEmbedUrl($account);
            $label = '@'.$account['username'].' on '.$provider;
        }

        if (is_numeric($maxHeight) && (int) $maxHeight > 0) {
            $height = min($height, (int) $maxHeight);
        }

        $payload = [
            'version' => '1.0',
            'type' => 'rich',
            'title' => $title,
            'author_name' => trim((string) ($account['display_name'] ?? '')) ?: '@'.$account['username'],
            'author_url' => (string) $account['url'],
            'provider_name' => $provider,
            'provider_url' => url('/'),
            'cache_age' => 3600,
            'width' => $width,
            'height' => $height,
            'html' => '<iframe src="'.e($src).'" class="pixelfed__embed" title="'.e($label).'" width="'.$width.'" height="'.$height.'" style="max-width:100%;border:0" loading="lazy" allowfullscreen></iframe>',
        ];

        if (is_string($thumb) && $thumb !== '') {
            $payload['thumbnail_url'] = $thumb;
        }

        return $payload;
    }

    public static function resolve(string $url): ?array
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '' || ! in_array($host, self::hosts(), true)) {
            return null;
        }

        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        if (preg_match('#^/p/([\w.\-]+)/(\d+)(?:/embed)?$#', $path, $match)) {
            $status = self::post($match[2], $match[1]);

            return $status ? ['kind' => 'post', 'status' => $status] : null;
        }

        if (preg_match('#^/@?([\w.\-]+)(?:/embed)?$#', $path, $match)) {
            $account = self::profile($match[1]);

            return $account ? ['kind' => 'profile', 'account' => $account] : null;
        }

        return null;
    }

    protected static function hosts(): array
    {
        return array_values(array_unique(array_filter([
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            strtolower((string) config('pixelfed.domain.app')),
        ])));
    }
}
