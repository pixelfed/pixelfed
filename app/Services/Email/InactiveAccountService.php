<?php

namespace App\Services\Email;

use App\Models\EmailPreference;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Carbon;

class InactiveAccountService
{
    public const int AFTER_MONTHS = 6;

    public const int BEFORE_MONTHS = 12;

    public const int PHOTOS = 3;

    public const int BATCH = 2000;

    /**
     * @return list<int>
     */
    public static function claim(int $limit): array
    {
        $ids = User::query()
            ->whereBetween('last_active_at', [
                Carbon::now()->subMonthsNoOverflow(self::BEFORE_MONTHS),
                Carbon::now()->subMonthsNoOverflow(self::AFTER_MONTHS),
            ])
            ->whereNull('status')
            ->whereNull('parent_id')
            ->whereNotNull('email_verified_at')
            ->whereNotNull('profile_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('email_preferences')
                ->whereColumn('email_preferences.user_id', 'users.id')
                ->where(fn ($w) => $w->where('inactive_reminder', false)->orWhereNotNull('inactive_sent_at')))
            ->orderByDesc('last_active_at')
            ->limit(min($limit, self::BATCH))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $now = Carbon::now();

        foreach (array_chunk($ids, 500) as $chunk) {
            EmailPreference::query()->upsert(
                array_map(fn (int $id): array => ['user_id' => $id, 'inactive_sent_at' => $now], $chunk),
                ['user_id'],
                ['inactive_sent_at']
            );
        }

        return $ids;
    }

    /**
     * @return array{months: int, since: Carbon, posts: int, likes: int, comments: int, followers: int, photos: list<array<string, mixed>>}|null
     */
    public static function build(User $user): ?array
    {
        $since = $user->last_active_at;
        $profile = Profile::query()->find($user->profile_id);

        if (! $since || ! $profile || $profile->status !== null) {
            return null;
        }

        return [
            'months' => max(1, (int) $since->diffInMonths(Carbon::now())),
            'since' => $since,
            'posts' => (int) $profile->status_count,
            ...EmailActivityService::counts((int) $profile->id, $since),
            'photos' => self::photos((int) $profile->id),
        ];
    }

    public static function away(User $user): bool
    {
        return $user->last_active_at !== null
            && $user->last_active_at->lte(Carbon::now()->subMonthsNoOverflow(self::AFTER_MONTHS));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function photos(int $profileId): array
    {
        $photos = [];
        $ids = EmailPhotoService::query()->where('profile_id', $profileId)->orderByDesc('id')->limit(self::PHOTOS * 3)->pluck('id');

        foreach ($ids as $id) {
            if ($photo = EmailPhotoService::photo($id)) {
                $photos[] = $photo;
            }

            if (count($photos) === self::PHOTOS) {
                return $photos;
            }
        }

        return [];
    }
}
