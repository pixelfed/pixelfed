<?php

namespace App\Services;

use App\Models\Newsroom;
use App\Util\Site\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

class NewsroomService
{
    public const LIVE_KEY = 'pf:services:newsroom:live:v1';

    public const READ_KEY = 'newsroom:read:profileid:';

    public const SEEN_KEY = 'pf:services:newsroom:seen:';

    public const MAX_LIVE = 5;

    private const LIVE_TTL = 300;

    public const STYLE_KEY = 'instance.announcements.style';

    public const STYLES = ['strip', 'card', 'raised', 'blue', 'ring'];

    public static function bannerStyle(): string
    {
        $style = config_cache(self::STYLE_KEY);

        return is_string($style) && in_array($style, self::STYLES, true) ? $style : 'strip';
    }

    public static function setBannerStyle(string $style): void
    {
        ConfigCacheService::put(self::STYLE_KEY, $style);
        Config::refresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function live(): array
    {
        return Cache::remember(self::LIVE_KEY, self::LIVE_TTL, function () {
            return Newsroom::query()
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->where('show_timeline', true)
                ->orderByDesc('published_at')
                ->limit(self::MAX_LIVE)
                ->get()
                ->map(fn (Newsroom $post) => self::present($post))
                ->values()
                ->all();
        }) ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Newsroom $post): array
    {
        $url = $post->published_at ? $post->permalink() : null;

        return [
            'id' => (string) $post->id,
            'title' => (string) $post->title,
            'summary' => (string) ($post->summary ?? ''),
            'url' => filled($post->body) || $post->show_link ? $url : null,
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return Builder<Newsroom>
     */
    public static function publishedQuery(bool $signedIn): Builder
    {
        return Newsroom::query()
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->when(! $signedIn, fn ($query) => $query->where('auth_only', false));
    }

    public static function findPublished(int|string $year, int|string $month, string $slug, bool $signedIn): ?Newsroom
    {
        if (! ctype_digit((string) $year) || ! ctype_digit((string) $month) || $slug === '' || strlen($slug) > 200) {
            return null;
        }

        return self::publishedQuery($signedIn)
            ->where('slug', $slug)
            ->whereYear('published_at', (int) $year)
            ->whereMonth('published_at', (int) $month)
            ->first();
    }

    public static function path(Newsroom $post): string
    {
        return '/site/newsroom/'.$post->published_at?->format('Y/m').'/'.$post->slug;
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentPublic(Newsroom $post, bool $full = false): array
    {
        $body = filled($post->body) ? trim(SitePageService::clean((string) $post->body)) : '';
        $header = $post->header_photo_url;

        $out = [
            'id' => (string) $post->id,
            'title' => (string) $post->title,
            'slug' => (string) $post->slug,
            'summary' => (string) ($post->summary ?? ''),
            'category' => filled($post->category) && $post->category !== 'update' ? (string) $post->category : null,
            'header_photo_url' => is_string($header) && preg_match('#^https?://#i', $header) ? $header : null,
            'path' => self::path($post),
            'url' => $post->permalink(),
            'has_body' => trim(strip_tags($body)) !== '',
            'auth_only' => (bool) $post->auth_only,
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
        ];

        if ($full) {
            $out['body'] = $out['has_body'] ? $body : '';
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function announcements(int $profileId): array
    {
        $live = self::live();

        if ($live === []) {
            return [];
        }

        $read = self::readIds($profileId);
        self::markSeen($profileId, array_column($live, 'id'));

        return array_map(fn (array $item) => self::announcement($item, in_array($item['id'], $read, true)), $live);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function announcement(array $item, bool $read): array
    {
        $content = '<p><strong>'.e($item['title']).'</strong></p>';

        if ($item['summary'] !== '') {
            $content .= '<p>'.nl2br(e($item['summary'])).'</p>';
        }

        if ($item['url']) {
            $content .= '<p><a href="'.e($item['url']).'" rel="noopener noreferrer" target="_blank">Read more</a></p>';
        }

        $published = $item['published_at'] ? Carbon::parse($item['published_at'])->format('Y-m-d\TH:i:s.v\Z') : null;
        $updated = $item['updated_at'] ? Carbon::parse($item['updated_at'])->format('Y-m-d\TH:i:s.v\Z') : $published;

        return [
            'id' => $item['id'],
            'content' => $content,
            'starts_at' => null,
            'ends_at' => null,
            'all_day' => false,
            'published_at' => $published,
            'updated_at' => $updated,
            'read' => $read,
            'mentions' => [],
            'statuses' => [],
            'tags' => [],
            'emojis' => [],
            'reactions' => [],
            'title' => $item['title'],
            'summary' => $item['summary'],
            'url' => $item['url'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function readIds(int $profileId): array
    {
        try {
            $ids = Redis::connection()->smembers(self::READ_KEY.$profileId);
        } catch (Throwable) {
            return [];
        }

        return array_map('strval', is_array($ids) ? $ids : []);
    }

    public static function dismiss(int $profileId, int $id): void
    {
        try {
            Redis::connection()->sadd(self::READ_KEY.$profileId, (string) $id);
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<int, string>  $ids
     */
    public static function markSeen(int $profileId, array $ids): void
    {
        try {
            foreach ($ids as $id) {
                Redis::connection()->sadd(self::SEEN_KEY.$id, (string) $profileId);
            }
        } catch (Throwable) {
        }
    }

    public static function seen(int $id): int
    {
        try {
            return (int) Redis::connection()->scard(self::SEEN_KEY.$id);
        } catch (Throwable) {
            return 0;
        }
    }

    public static function forget(?int $id = null): void
    {
        Cache::forget(self::LIVE_KEY);

        if ($id !== null) {
            try {
                Redis::connection()->del(self::SEEN_KEY.$id);
            } catch (Throwable) {
            }
        }
    }
}
