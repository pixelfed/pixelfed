<?php

namespace App\Services;

use App\Models\Follower;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Support\Collection;

class StarterKitPickService
{
    public const int MAX = 5;

    public const int WELCOME_DAYS = 7;

    public const string SEEN = 'seen_kit_picks';

    private const string KEY = 'pixelfed.starter_kits.picks';

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        $raw = (string) config_cache(self::KEY);

        return array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public static function store(array $ids): void
    {
        $clean = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, self::MAX);

        ConfigCacheService::put(self::KEY, implode(',', $clean));
    }

    public static function picked(int|string $kitId): bool
    {
        return in_array((int) $kitId, self::ids(), true);
    }

    public static function blocked(StarterKit $kit): ?string
    {
        if ($kit->isRemote()) {
            return 'Kits from other servers cannot be shown to new people.';
        }

        if ($kit->hidden_at) {
            return 'Hidden kits cannot be shown to new people.';
        }

        if ($kit->sensitive) {
            return 'Sensitive kits cannot be shown to new people.';
        }

        if (! $kit->discoverable) {
            return 'Unlisted kits cannot be shown to new people.';
        }

        if (! StarterKitFederationService::owner($kit)) {
            return 'This kit is not available.';
        }

        if (! StarterKitItem::query()->where('starter_kit_id', $kit->id)->where('state', StarterKitItem::STATE_ACCEPTED)->exists()) {
            return 'Kits with nobody in them cannot be shown to new people.';
        }

        return null;
    }

    /**
     * @return Collection<int, StarterKit>
     */
    public static function stored(): Collection
    {
        $ids = self::ids();

        if ($ids === []) {
            return collect();
        }

        $kits = StarterKit::query()->with('profile')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $kits->get($id))->filter()->values();
    }

    /**
     * @return Collection<int, StarterKit>
     */
    public static function kits(): Collection
    {
        if (! StarterKitService::enabled()) {
            return collect();
        }

        return self::stored()->filter(fn (StarterKit $kit) => self::blocked($kit) === null)->values();
    }

    public static function add(StarterKit $kit): bool
    {
        $ids = self::ids();

        if (in_array((int) $kit->id, $ids, true)) {
            return false;
        }

        $ids[] = (int) $kit->id;
        self::store($ids);
        StarterKitModerationService::notify($kit, StarterKitModerationService::PICKED);

        return true;
    }

    public static function drop(int|string $kitId): void
    {
        $ids = self::ids();

        if (in_array((int) $kitId, $ids, true)) {
            self::store(array_values(array_filter($ids, fn (int $id) => $id !== (int) $kitId)));
        }
    }

    public static function shouldWelcome(?User $user): bool
    {
        if (! $user || ! $user->profile_id || self::ids() === []) {
            return false;
        }

        if (! self::eligible($user) || self::seen((int) $user->id)) {
            return false;
        }

        return self::kits()->isNotEmpty();
    }

    public static function eligible(User $user): bool
    {
        if ($user->created_at && $user->created_at->gte(now()->subDays(self::WELCOME_DAYS))) {
            return true;
        }

        return ! Follower::query()->where('profile_id', $user->profile_id)->exists();
    }

    public static function seen(int $userId): bool
    {
        $other = UserSetting::query()->where('user_id', $userId)->value('other');
        $other = is_string($other) ? json_decode($other, true) : $other;

        return is_array($other) && ! empty($other[self::SEEN]);
    }

    public static function markSeen(int $userId): void
    {
        $settings = UserSetting::query()->firstOrCreate(['user_id' => $userId]);
        $other = is_array($settings->other) ? $settings->other : [];

        if (! empty($other[self::SEEN])) {
            return;
        }

        $other[self::SEEN] = now()->toAtomString();
        $settings->other = $other;
        $settings->save();
    }
}
