<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LandingContentService
{
    public const POPULAR_DAYS = 7;

    public const POPULAR_LIMIT = 15;

    public const DEFAULT_MIN_LIKES = 30;

    public const MAX_MIN_LIKES = 100000;

    public const MAX_CREATORS = 12;

    public const MOSAIC_MINIMUM = 8;

    /**
     * @param  array<string, mixed>|null  $draft
     * @return array<string, mixed>
     */
    public static function payload(?array $draft = null): array
    {
        $layout = is_string($draft['layout'] ?? null) && isset(LandingLayoutService::SECTIONS[$draft['layout']])
            ? $draft['layout']
            : LandingLayoutService::layout();
        $layouts = is_array($draft['layouts'] ?? null) ? LandingLayoutService::merge($draft['layouts']) : LandingLayoutService::layouts();
        $config = $layouts[$layout];
        $sections = $config['sections'];
        $options = $config['options'];
        $minLikes = is_int($draft['min_likes'] ?? null) ? max(0, min($draft['min_likes'], self::MAX_MIN_LIKES)) : self::minLikes();
        $ids = is_array($draft['creators'] ?? null) ? self::cleanIds($draft['creators']) : self::creatorIds();
        $on = fn (string $key): bool => (bool) ($sections[$key] ?? false);

        $wantsCreators = match ($layout) {
            'feed' => $on('featured') || $on('creators'),
            'spotlight' => $on('spotlight') || $on('creators'),
            default => $on('creators'),
        };
        $creators = $wantsCreators ? self::creators($ids, $layout === 'spotlight' ? 3 : 1) : [];
        $open = array_map(fn (array $creator) => (string) $creator['account']['id'], $creators);

        return [
            'layout' => $layout,
            'sections' => $sections,
            'options' => array_diff_key($options, ['run_by' => true]),
            'copy' => array_filter($config['copy'], fn (string $text) => $text !== ''),
            'min_likes' => $minLikes,
            'popular' => $on('popular') ? self::popular($minLikes) : [],
            'creators' => $creators,
            'featured' => $layout === 'feed' && $on('featured') ? self::featured($open) : [],
            'spotlight' => $layout === 'spotlight' && $on('spotlight') ? self::spotlight($open, (string) ($options['who'] ?? 'rotate')) : null,
            'run_by' => $layout === 'server' && $on('run_by') ? self::runBy($options['run_by'] ?? null) : null,
            'since' => $layout === 'server' && $on('details') ? self::since() : null,
            'banner' => self::banner(),
        ];
    }

    public static function minLikes(): int
    {
        $value = config_cache('instance.landing.popular_min_likes');

        return is_numeric($value) ? max(0, min((int) $value, self::MAX_MIN_LIKES)) : self::DEFAULT_MIN_LIKES;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function popular(?int $minLikes = null): array
    {
        $min = $minLikes ?? self::minLikes();

        $ids = Cache::remember('pf:public:landing:popular:v2:'.$min, 900, function () use ($min) {
            return self::popularQuery($min)
                ->orderByDesc('likes_count')
                ->orderByDesc('id')
                ->limit(self::POPULAR_LIMIT * 4)
                ->pluck('id')
                ->all();
        });

        $posts = [];

        foreach ($ids as $id) {
            $status = self::photo($id);

            if (! $status) {
                continue;
            }

            $posts[] = $status;

            if (count($posts) >= self::POPULAR_LIMIT) {
                break;
            }
        }

        return $posts;
    }

    public static function qualifying(int $minLikes): int
    {
        return DB::query()->fromSub(self::popularQuery($minLikes)->limit(1000), 'qualifying')->count();
    }

    /**
     * @return array<int, string>
     */
    public static function creatorIds(): array
    {
        $ids = json_decode((string) config_cache('instance.landing.featured_creators'), true);

        return is_array($ids) ? self::cleanIds($ids) : [];
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<int, string>
     */
    public static function cleanIds(array $ids): array
    {
        return array_slice(array_values(array_unique(array_map('strval', array_filter($ids, 'is_numeric')))), 0, self::MAX_CREATORS);
    }

    /**
     * @param  array<int, string>|null  $ids
     * @return array<int, array{account: array<string, mixed>, cover: array<string, mixed>, more: array<int, array<string, mixed>>}>
     */
    public static function creators(?array $ids = null, int $photos = 1): array
    {
        $ids ??= self::creatorIds();

        if ($ids === []) {
            return [];
        }

        $photos = max(1, min($photos, 3));

        return Cache::remember('pf:public:landing:creators:v2:'.$photos.':'.md5(implode(',', $ids)), 600, function () use ($ids, $photos) {
            $out = [];

            foreach ($ids as $id) {
                $account = PublicContentService::account($id);

                if (! $account || ! ($account['local'] ?? false) || ! PublicContentService::accountIsOpen($account)) {
                    continue;
                }

                $covers = self::covers((int) $id, $photos);

                if ($covers) {
                    $out[] = ['account' => $account, 'cover' => $covers[0], 'more' => array_slice($covers, 1)];
                }
            }

            return $out;
        });
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<int, array<string, mixed>>
     */
    public static function featured(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $statusIds = Cache::remember('pf:public:landing:featured:v1:'.md5(implode(',', $ids)), 600, function () use ($ids) {
            return self::photos()
                ->whereIn('profile_id', $ids)
                ->orderByDesc('id')
                ->limit(self::POPULAR_LIMIT * 4)
                ->pluck('id')
                ->all();
        });

        $posts = [];

        foreach ($statusIds as $id) {
            if ($status = self::photo($id)) {
                $posts[] = $status;
            }

            if (count($posts) >= self::POPULAR_LIMIT) {
                break;
            }
        }

        return $posts;
    }

    /**
     * @param  array<int, string>  $ids
     */
    public static function spotlight(array $ids, string $who): ?string
    {
        if ($ids === []) {
            return null;
        }

        return $ids[$who === 'first' ? 0 : now()->dayOfYear % count($ids)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function runBy(mixed $id): ?array
    {
        $id = LandingLayoutService::runById($id);

        return $id ? PublicContentService::account($id) : null;
    }

    public static function since(): ?string
    {
        $year = Cache::remember('pf:public:landing:since:v1', 86400, function () {
            $first = User::query()->orderBy('id')->first(['id', 'created_at']);

            return $first?->created_at?->format('Y');
        });

        return is_string($year) ? $year : null;
    }

    public static function banner(): ?string
    {
        $banner = config_cache('app.banner_image');

        if (! is_string($banner) || $banner === '' || str_ends_with($banner, 'headers/default.jpg')) {
            return null;
        }

        return $banner;
    }

    /**
     * @return array{id: string, username: string, display_name: string, emojis: array<int, mixed>, avatar: string|null, posts: int, problem: string|null}
     */
    public static function adminRow(Profile $profile): array
    {
        $account = AccountService::get($profile->id, true);

        return [
            'id' => (string) $profile->id,
            'username' => (string) $profile->username,
            'display_name' => (string) ($profile->name ?: $profile->username),
            'emojis' => is_array($account) ? ($account['emojis'] ?? []) : [],
            'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
            'posts' => (int) $profile->status_count,
            'problem' => self::eligibility($profile),
        ];
    }

    public static function eligibility(Profile $profile): ?string
    {
        if ($profile->domain !== null || ! $profile->user_id) {
            return 'Not a local account';
        }

        if ($profile->status !== null) {
            return 'Suspended';
        }

        if ($profile->is_private) {
            return 'Private account';
        }

        return null;
    }

    /**
     * @return Builder<Status>
     */
    protected static function popularQuery(int $minLikes): Builder
    {
        $query = self::photos()
            ->where('id', '>', SnowflakeService::byDate(now()->subDays(self::POPULAR_DAYS)))
            ->where('likes_count', '>=', $minLikes);

        MemberRoleService::excludeFrom($query, 'trending', 'statuses.profile_id');

        $hidden = AdminShadowFilterService::getHideFromPublicFeedsList();

        if ($hidden) {
            $query->whereNotIn('profile_id', $hidden);
        }

        return $query;
    }

    /**
     * @return Builder<Status>
     */
    protected static function photos(): Builder
    {
        return Status::query()
            ->select(['id', 'profile_id'])
            ->whereNull('uri')
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id')
            ->where('scope', 'public')
            ->where('is_nsfw', false)
            ->whereIn('type', ['photo', 'photo:album']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected static function covers(int $profileId, int $count): array
    {
        $ids = self::photos()->where('profile_id', $profileId)->orderByDesc('id')->limit(10 + $count * 2)->pluck('id');
        $out = [];

        foreach ($ids as $id) {
            if ($status = self::photo($id)) {
                $out[] = $status;
            }

            if (count($out) >= $count) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected static function photo(int|string $id): ?array
    {
        $status = PublicContentService::status($id);

        if (! $status || ($status['sensitive'] ?? false) || ($status['visibility'] ?? null) !== 'public') {
            return null;
        }

        foreach ($status['media_attachments'] ?? [] as $media) {
            if (($media['type'] ?? null) === 'image') {
                return $status;
            }
        }

        return null;
    }
}
