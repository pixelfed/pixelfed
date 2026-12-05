<?php

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\UserSetting;
use Illuminate\Support\Facades\Cache;

class CollectionNotificationService
{
    public const string ACTION = 'collection';

    public const string SETTING = 'notify_collections';

    public const int REPEAT_DAYS = 7;

    public const int HOURLY_LIMIT = 10;

    private const string LIMIT_KEY = 'pf:services:collection-notifications:';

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

    public static function notify(CollectionItem $item, Status $status, Profile $collector): void
    {
        $authorId = (int) $status->profile_id;
        $collectorId = (int) $collector->id;

        if ($authorId === $collectorId || $status->uri !== null || ! self::enabled($authorId)) {
            return;
        }

        if (CollectionService::blocksEither($authorId, $collectorId) || in_array($collectorId, array_map('intval', UserFilterService::mutes($authorId)), true)) {
            return;
        }

        if (CollectionService::blocksDomain($authorId, $collector->domain)) {
            return;
        }

        if (! Cache::add(self::LIMIT_KEY.'item:'.$item->collection_id.':'.$status->id, 1, now()->addDays(self::REPEAT_DAYS))) {
            return;
        }

        $pair = self::LIMIT_KEY.'pair:'.$collectorId.':'.$authorId;
        Cache::add($pair, 0, now()->addHour());

        if ((int) Cache::increment($pair) > self::HOURLY_LIMIT) {
            return;
        }

        NotificationService::firstOrCreateNotification($authorId, $collectorId, self::ACTION, (int) $item->id, CollectionItem::class);
    }

    public static function forget(CollectionItem $item): void
    {
        Notification::query()
            ->where('item_type', CollectionItem::class)
            ->where('item_id', $item->id)
            ->get()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->delete();
            });
    }
}
