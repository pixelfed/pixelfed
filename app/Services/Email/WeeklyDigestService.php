<?php

namespace App\Services\Email;

use App\Models\EmailPreference;
use App\Models\User;
use App\Services\FollowerService;
use App\Services\SnowflakeService;
use App\Services\UserFilterService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class WeeklyDigestService
{
    public const int PHOTOS = 5;

    public const int PER_PERSON = 2;

    public const int NEW_FOLLOWERS = 3;

    public const int POOL_SIZE = 10000;

    public const int BATCH = 2000;

    private const string POOL_KEY = 'pf:emails:digest:pool:v1:';

    private const string FLOOR_KEY = 'pf:emails:digest:floor:v1:';

    /**
     * @return array{from: Carbon, to: Carbon}
     */
    public static function week(): array
    {
        $to = Carbon::now()->startOfWeek(Carbon::MONDAY);

        return ['from' => $to->copy()->subWeek(), 'to' => $to];
    }

    /**
     * @return list<int>
     */
    public static function claim(int $limit): array
    {
        $week = self::week();

        $ids = EmailPreference::query()
            ->where('weekly_digest', true)
            ->where(fn ($q) => $q->whereNull('digest_sent_at')->orWhere('digest_sent_at', '<', $week['to']))
            ->orderBy('digest_sent_at')
            ->limit(min($limit, self::BATCH))
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach (array_chunk($ids, 500) as $chunk) {
            EmailPreference::query()->whereIn('user_id', $chunk)->update(['digest_sent_at' => Carbon::now()]);
        }

        if ($ids !== []) {
            self::floor($week);
            self::pool($week);
        }

        return $ids;
    }

    /**
     * @return array{from: Carbon, to: Carbon, likes: int, comments: int, followers: int, photos: list<array<string, mixed>>, new_followers: list<array{acct: string, url: string}>}|null
     */
    public static function build(User $user): ?array
    {
        $week = self::week();
        $profileId = (int) $user->profile_id;
        $floor = self::floor($week);
        $counts = EmailActivityService::counts($profileId, $week['from'], $week['to'], $floor);
        $photos = self::photos($profileId, $week);

        if (array_sum($counts) === 0 && $photos === []) {
            return null;
        }

        return [
            ...$week,
            ...$counts,
            'photos' => $photos,
            'new_followers' => $counts['followers'] > 0
                ? EmailActivityService::newFollowers($profileId, $week['from'], $week['to'], self::NEW_FOLLOWERS, $floor)
                : [],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon}  $week
     */
    protected static function floor(array $week): int
    {
        return (int) Cache::remember(self::FLOOR_KEY.$week['from']->toDateString(), 86400, fn () => EmailActivityService::floor($week['from']));
    }

    /**
     * @param  array{from: Carbon, to: Carbon}  $week
     * @return list<array<string, mixed>>
     */
    protected static function photos(int $profileId, array $week): array
    {
        $following = array_flip(array_map('intval', FollowerService::getFollowingIds($profileId)));
        $excluded = array_flip(array_map('intval', UserFilterService::excluded($profileId)));
        unset($following[$profileId]);

        $photos = [];
        $perPerson = [];

        foreach (self::pool($week) as [$statusId, $authorId]) {
            if (! isset($following[$authorId]) || isset($excluded[$authorId]) || ($perPerson[$authorId] ?? 0) >= self::PER_PERSON) {
                continue;
            }

            $photo = EmailPhotoService::photo($statusId);

            if (! $photo) {
                continue;
            }

            $photos[] = $photo;
            $perPerson[$authorId] = ($perPerson[$authorId] ?? 0) + 1;

            if (count($photos) === self::PHOTOS) {
                break;
            }
        }

        return count($photos) % 2 === 0 ? array_slice($photos, 0, max(0, count($photos) - 1)) : $photos;
    }

    /**
     * @param  array{from: Carbon, to: Carbon}  $week
     * @return list<array{0: int, 1: int}>
     */
    protected static function pool(array $week): array
    {
        return Cache::remember(self::POOL_KEY.$week['from']->toDateString(), 21600, fn () => EmailPhotoService::query()
            ->where('id', '>=', SnowflakeService::byDate($week['from']))
            ->where('id', '<', SnowflakeService::byDate($week['to']))
            ->orderByDesc('likes_count')
            ->orderByDesc('id')
            ->limit(self::POOL_SIZE)
            ->toBase()
            ->get(['id', 'profile_id'])
            ->map(fn ($row): array => [(int) $row->id, (int) $row->profile_id])
            ->all());
    }
}
