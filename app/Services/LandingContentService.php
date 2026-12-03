<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\Status;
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
     * @return array{popular: array<int, array<string, mixed>>, creators: array<int, array{account: array<string, mixed>, cover: array<string, mixed>}>, banner: string|null}
     */
    public static function payload(): array
    {
        return [
            'popular' => (bool) config_cache('instance.landing.show_explore') ? self::popular() : [],
            'creators' => self::creators(),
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
    public static function popular(): array
    {
        $min = self::minLikes();

        $ids = Cache::remember('pf:public:landing:popular:v2:'.$min, 900, function () use ($min) {
            return self::popularQuery($min)
                ->orderByDesc('likes_count')
                ->orderByDesc('id')
                ->limit(self::POPULAR_LIMIT * 4)
                ->pluck('id')
                ->all();
        });

        $posts = [];
        $seen = [];

        foreach ($ids as $id) {
            $status = self::photo($id);

            if (! $status || isset($seen[$status['account']['id']])) {
                continue;
            }

            $seen[$status['account']['id']] = true;
            $posts[] = $status;

            if (count($posts) >= self::POPULAR_LIMIT) {
                break;
            }
        }

        return $posts;
    }

    public static function qualifying(int $minLikes): int
    {
        return DB::query()->fromSub(self::popularQuery($minLikes)->limit(1000), 'qualifying')->distinct()->count('profile_id');
    }

    /**
     * @return array<int, string>
     */
    public static function creatorIds(): array
    {
        $ids = json_decode((string) config_cache('instance.landing.featured_creators'), true);

        if (! is_array($ids)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_map('strval', array_filter($ids, 'is_numeric')))), 0, self::MAX_CREATORS);
    }

    /**
     * @return array<int, array{account: array<string, mixed>, cover: array<string, mixed>}>
     */
    public static function creators(): array
    {
        $ids = self::creatorIds();

        if ($ids === []) {
            return [];
        }

        return Cache::remember('pf:public:landing:creators:v1:'.md5(implode(',', $ids)), 600, function () use ($ids) {
            $out = [];

            foreach ($ids as $id) {
                $account = PublicContentService::account($id);

                if (! $account || ! ($account['local'] ?? false) || ! PublicContentService::accountIsOpen($account)) {
                    continue;
                }

                $cover = self::cover((int) $id);

                if ($cover) {
                    $out[] = ['account' => $account, 'cover' => $cover];
                }
            }

            return $out;
        });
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
     * @return array{id: string, username: string, display_name: string, avatar: string|null, posts: int, problem: string|null}
     */
    public static function adminRow(Profile $profile): array
    {
        $account = AccountService::get($profile->id, true);

        return [
            'id' => (string) $profile->id,
            'username' => (string) $profile->username,
            'display_name' => (string) ($profile->name ?: $profile->username),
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
     * @return array<string, mixed>|null
     */
    protected static function cover(int $profileId): ?array
    {
        $ids = self::photos()->where('profile_id', $profileId)->orderByDesc('id')->limit(10)->pluck('id');

        foreach ($ids as $id) {
            if ($status = self::photo($id)) {
                return $status;
            }
        }

        return null;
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
