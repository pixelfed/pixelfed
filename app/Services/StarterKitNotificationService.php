<?php

namespace App\Services;

use App\Models\FeatureAuthorization;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\StarterKitItem;
use App\Models\UserSetting;
use Illuminate\Support\Facades\Cache;

class StarterKitNotificationService
{
    public const string ACTION = 'starter_kit';

    public const string SETTING = 'notify_starter_kits';

    public const int REPEAT_DAYS = 7;

    public const int HOURLY_LIMIT = 10;

    private const string LIMIT_KEY = 'pf:services:starter-kit-notifications:';

    public static function enabled(int $profileId): bool
    {
        $userId = Profile::query()->whereKey($profileId)->whereNull('domain')->value('user_id');

        if (! $userId) {
            return false;
        }

        $other = UserSetting::query()->where('user_id', $userId)->value('other');
        $other = is_string($other) ? json_decode($other, true) : $other;

        return ! is_array($other) || ($other[self::SETTING] ?? true) !== false;
    }

    public static function setEnabled(UserSetting $settings, bool $enabled): void
    {
        $other = is_array($settings->other) ? $settings->other : [];
        $other[self::SETTING] = $enabled;
        $settings->other = $other;
        $settings->save();
    }

    public static function notify(StarterKitItem $item, Profile $curator): void
    {
        $memberId = (int) $item->profile_id;
        $curatorId = (int) $curator->id;
        $member = $item->profile;

        if (! $member || $member->domain !== null || $memberId === $curatorId || ! self::enabled($memberId)) {
            return;
        }

        if (CollectionService::blocksEither($memberId, $curatorId) || in_array($curatorId, array_map('intval', UserFilterService::mutes($memberId)), true)) {
            return;
        }

        if (! Cache::add(self::LIMIT_KEY.'item:'.$item->starter_kit_id.':'.$memberId, 1, now()->addDays(self::REPEAT_DAYS))) {
            return;
        }

        $pair = self::LIMIT_KEY.'pair:'.$curatorId.':'.$memberId;
        Cache::add($pair, 0, now()->addHour());

        if ((int) Cache::increment($pair) > self::HOURLY_LIMIT) {
            return;
        }

        NotificationService::firstOrCreateNotification($memberId, $curatorId, self::ACTION, (int) $item->id, StarterKitItem::class);
    }

    public static function notifyRemote(FeatureAuthorization $auth, Profile $curator): void
    {
        $memberId = (int) $auth->profile_id;
        $curatorId = (int) $curator->id;

        if ($curator->domain === null || ! $auth->isApproved() || ! self::enabled($memberId) || ! StarterKitService::enabled()) {
            return;
        }

        if (CollectionService::blocksEither($memberId, $curatorId) || in_array($curatorId, array_map('intval', UserFilterService::mutes($memberId)), true)) {
            return;
        }

        if (CollectionService::blocksDomain($memberId, $curator->domain)) {
            return;
        }

        $pair = self::LIMIT_KEY.'pair:'.$curatorId.':'.$memberId;
        Cache::add($pair, 0, now()->addHour());

        if ((int) Cache::increment($pair) > self::HOURLY_LIMIT) {
            return;
        }

        NotificationService::firstOrCreateNotification($memberId, $curatorId, self::ACTION, (int) $auth->id, FeatureAuthorization::class);
    }

    public static function forgetFeature(FeatureAuthorization $auth): void
    {
        Notification::query()
            ->where('item_type', FeatureAuthorization::class)
            ->where('item_id', $auth->id)
            ->get()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->delete();
            });
    }

    /**
     * @param  iterable<StarterKitItem>  $items
     */
    public static function forget(iterable $items): void
    {
        $ids = [];

        foreach ($items as $item) {
            $ids[] = (int) $item->id;
        }

        if ($ids === []) {
            return;
        }

        Notification::query()
            ->where('item_type', StarterKitItem::class)
            ->whereIn('item_id', $ids)
            ->get()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->delete();
            });
    }
}
