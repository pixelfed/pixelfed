<?php

namespace App\Services;

use App\Models\DiscoverFeedback;
use App\Models\DiscoverSetting;
use App\Models\Profile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoverFeedService
{
    public const string FEED_FOR_YOU = 'for_you';

    public const string FEED_TRENDING = 'trending';

    public const string STATE_POPULAR = 'popular';

    public const string STATE_LEARNING = 'learning';

    public const string STATE_PERSONAL = 'personal';

    public const string STATE_OFF = 'off';

    public const int PAGE_SIZE = 24;

    public const int PRUNE_DAYS = 180;

    private const string BLOCKED_BY_KEY = 'pf:discover:blocked-by:';

    /**
     * @return array{ids: list<int>, next_cursor: string|null}|null
     */
    public static function page(?int $viewerId, string $feed, ?string $cursor, int $limit = self::PAGE_SIZE): ?array
    {
        $lists = DiscoverRankingService::lists();
        $setting = $viewerId ? self::settings($viewerId) : null;
        $personal = $feed === self::FEED_FOR_YOU && $setting && self::personalizes($setting)
            ? DiscoverPersonalService::forYou($viewerId)
            : null;
        $ids = $personal['ids'] ?? self::source($lists, $feed);

        if ($ids === null) {
            return null;
        }

        $skip = $viewerId ? self::excluded($viewerId, self::showsOwn($setting)) : ['posts' => [], 'authors' => []];
        $removed = DiscoverRemovalService::sets();
        $authors = ($skip['authors'] ? array_flip($skip['authors']) : []) + $removed['accounts'] + SensitiveProfileService::lookup();
        $posts = ($skip['posts'] ? array_flip($skip['posts']) : []) + $removed['posts'];
        $authorOf = $lists['authors'];
        $offset = self::offset($cursor);
        $out = [];
        $position = $offset;
        $total = count($ids);

        while ($position < $total && count($out) < $limit) {
            $id = $ids[$position];
            $position++;

            if (isset($posts[$id]) || ($personal && ! isset($authorOf[$id])) || ($authors && isset($authors[$authorOf[$id] ?? 0]))) {
                continue;
            }

            $out[] = $id;
        }

        return ['ids' => $out, 'next_cursor' => $position < $total ? (string) $position : null];
    }

    /**
     * @param  array{for_you: list<int>, trending: list<int>, categories: array<string, list<int>>}  $lists
     * @return list<int>|null
     */
    public static function source(array $lists, string $feed): ?array
    {
        return match ($feed) {
            self::FEED_FOR_YOU => $lists['for_you'],
            self::FEED_TRENDING => $lists['trending'],
            default => $lists['categories'][$feed] ?? null,
        };
    }

    public static function state(?int $viewerId, ?DiscoverSetting $setting = null): string
    {
        if (! $viewerId) {
            return self::STATE_POPULAR;
        }

        if (! self::personalizes($setting ?? self::settings($viewerId))) {
            return self::STATE_OFF;
        }

        return DiscoverPersonalService::isPersonal($viewerId) ? self::STATE_PERSONAL : self::STATE_LEARNING;
    }

    public static function warm(int $viewerId, ?DiscoverSetting $setting = null): void
    {
        if (self::personalizes($setting ?? self::settings($viewerId))) {
            DiscoverPersonalService::touch($viewerId);
        }
    }

    public static function available(): bool
    {
        return (bool) config_cache('pixelfed.discover.personalize');
    }

    public static function personalizes(DiscoverSetting $setting): bool
    {
        return (bool) $setting->personalized && self::available();
    }

    public static function showsOwn(?DiscoverSetting $setting): bool
    {
        return (bool) ($setting?->show_own_posts ?? true);
    }

    public static function markPersonal(int $profileId): void
    {
        $setting = self::settings($profileId);

        if ($setting->personal_at && $setting->personal_at->gt(Carbon::now()->subDay())) {
            return;
        }

        $setting->personal_at = Carbon::now();
        $setting->save();
    }

    public static function settings(int $profileId): DiscoverSetting
    {
        return DiscoverSetting::query()->firstOrNew(['profile_id' => $profileId], ['personalized' => true, 'show_own_posts' => true]);
    }

    /**
     * @return array{personalized: bool, show_own_posts: bool, in_navigation: bool, intro_seen: bool, available: bool}
     */
    public static function present(DiscoverSetting $setting): array
    {
        return [
            'personalized' => (bool) ($setting->personalized ?? true),
            'show_own_posts' => self::showsOwn($setting),
            'in_navigation' => (bool) ($setting->in_navigation ?? false),
            'intro_seen' => $setting->intro_seen_at !== null,
            'available' => self::available(),
        ];
    }

    /**
     * @param  array{personalized?: bool, show_own_posts?: bool, in_navigation?: bool, intro_seen?: bool}  $changes
     */
    public static function update(int $profileId, array $changes): DiscoverSetting
    {
        $setting = self::settings($profileId);

        if (array_key_exists('personalized', $changes)) {
            $setting->personalized = (bool) $changes['personalized'];
        }

        if (array_key_exists('show_own_posts', $changes)) {
            $setting->show_own_posts = (bool) $changes['show_own_posts'];
        }

        if (array_key_exists('in_navigation', $changes)) {
            $setting->in_navigation = (bool) $changes['in_navigation'];
        }

        if (! empty($changes['intro_seen']) && ! $setting->intro_seen_at) {
            $setting->intro_seen_at = Carbon::now();
        }

        $setting->save();

        if (! $setting->personalized) {
            DiscoverPersonalService::forget($profileId);
        }

        return $setting;
    }

    public static function inNavigation(int $profileId): bool
    {
        return (bool) DiscoverSetting::query()->where('profile_id', $profileId)->value('in_navigation');
    }

    public static function reset(int $profileId): DiscoverSetting
    {
        DiscoverFeedback::query()->where('profile_id', $profileId)->delete();

        $setting = self::settings($profileId);
        $setting->reset_at = Carbon::now();
        $setting->save();

        DiscoverPersonalService::forget($profileId);

        return $setting;
    }

    public static function hide(int $profileId, int $statusId, int $authorId, string $kind): void
    {
        $target = $kind === DiscoverFeedback::KIND_AUTHOR ? $authorId : $statusId;

        DiscoverFeedback::query()->firstOrCreate(
            ['profile_id' => $profileId, 'kind' => $kind, 'target_id' => $target],
            ['author_id' => $authorId]
        );

        if ($kind === DiscoverFeedback::KIND_POST) {
            DiscoverPersonalService::markStale($profileId);
        }
    }

    public static function unhide(int $profileId, int $statusId, int $authorId, string $kind): void
    {
        $target = $kind === DiscoverFeedback::KIND_AUTHOR ? $authorId : $statusId;

        DiscoverFeedback::query()->where('profile_id', $profileId)->where('kind', $kind)->where('target_id', $target)->delete();

        if ($kind === DiscoverFeedback::KIND_POST) {
            DiscoverPersonalService::markStale($profileId);
        }
    }

    public static function prune(): int
    {
        $total = 0;

        do {
            $deleted = DiscoverFeedback::query()
                ->where('created_at', '<', now()->subDays(self::PRUNE_DAYS))
                ->limit(1000)
                ->delete();
            $total += $deleted;
        } while ($deleted > 0);

        return $total;
    }

    public static function purgeProfile(int $profileId): void
    {
        DiscoverFeedback::query()->where('profile_id', $profileId)->delete();
        DiscoverSetting::query()->where('profile_id', $profileId)->delete();
        DiscoverPersonalService::forget($profileId);
    }

    /**
     * @return array{posts: list<int>, authors: list<int>}
     */
    public static function excluded(int $viewerId, bool $withOwn = false): array
    {
        $feedback = DiscoverFeedback::query()->where('profile_id', $viewerId)->get(['kind', 'target_id']);
        $authors = array_map('intval', [
            ...FollowerService::getFollowingIds($viewerId),
            ...UserFilterService::filters($viewerId),
            ...self::blockedBy($viewerId),
            ...$feedback->where('kind', DiscoverFeedback::KIND_AUTHOR)->pluck('target_id')->all(),
        ]);
        $authors = array_unique([...$authors, $viewerId]);

        if ($withOwn) {
            $authors = array_diff($authors, [$viewerId]);
        }

        return [
            'posts' => $feedback->where('kind', DiscoverFeedback::KIND_POST)->pluck('target_id')->map(fn ($id) => (int) $id)->values()->all(),
            'authors' => array_values($authors),
        ];
    }

    /**
     * @return list<int>
     */
    public static function blockedBy(int $viewerId): array
    {
        return Cache::remember(self::BLOCKED_BY_KEY.$viewerId, 600, fn () => DB::table('user_filters')
            ->where('filterable_id', $viewerId)
            ->where('filterable_type', Profile::class)
            ->where('filter_type', 'block')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    protected static function offset(?string $cursor): int
    {
        return $cursor !== null && ctype_digit($cursor) ? min((int) $cursor, 100000) : 0;
    }
}
