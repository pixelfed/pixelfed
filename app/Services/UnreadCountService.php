<?php

namespace App\Services;

use App\Models\FollowRequest;
use App\Models\Notification;
use App\Models\User;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class UnreadCountService
{
    const DEFAULT_LIMIT = 100;

    const MAX_LIMIT = 1000;

    /**
     * @return array{notifications: int, follow_requests: int, messages: array{primary: int, requests: int}, groups: array{notifications: int, invites: int}}
     */
    public static function all(User $user): array
    {
        $profileId = (int) $user->profile_id;

        return [
            'notifications' => self::notifications($profileId),
            'follow_requests' => self::followRequests($profileId),
            'messages' => self::messages($user),
            'groups' => self::groups($profileId),
        ];
    }

    public static function notifications(int $profileId, int $limit = self::DEFAULT_LIMIT, bool $extended = true): int
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $marker = self::notificationMarker($profileId);

        if ($marker === null) {
            return 0;
        }

        NotificationService::warmCache($profileId);
        $key = NotificationService::CACHE_KEY.$profileId;
        $raw = (int) Redis::zcount($key, '('.$marker, '+inf');

        if ($raw === 0) {
            return 0;
        }

        if ($raw > $limit * 1.5) {
            return $limit;
        }

        /** @var array<int, string> $ids */
        $ids = Redis::zrevrangebyscore($key, '+inf', '('.$marker, ['limit' => [0, $raw]]);
        $count = 0;

        foreach (NotificationService::getNotifications($ids, $profileId) as $item) {
            if (NotificationService::toMastodon($item, $extended)) {
                $count++;
            }
        }

        if ($count < $limit && $raw >= NotificationService::MAX_ITEMS) {
            /** @var array<int, string> $oldest */
            $oldest = Redis::zrange($key, 0, 0);
            $floor = isset($oldest[0]) ? (int) $oldest[0] : 0;
            if ($floor > $marker) {
                $count += DB::query()->fromSub(
                    Notification::whereProfileId($profileId)
                        ->where('id', '>', $marker)
                        ->where('id', '<', $floor)
                        ->select('id')
                        ->limit($limit - $count),
                    'unread'
                )->count();
            }
        }

        return min($count, $limit);
    }

    /**
     * @return array{last_read_id: string, previous_read_id: string|null}
     */
    public static function markNotificationsRead(int $profileId, ?int $lastReadId = null): array
    {
        $lastReadId ??= (int) Notification::whereProfileId($profileId)->max('id');
        $current = self::currentMarker($profileId);

        if ($current === null || $current < $lastReadId) {
            MarkerService::set($profileId, 'notifications', (string) $lastReadId);
        }

        return [
            'last_read_id' => (string) max($current ?? 0, $lastReadId),
            'previous_read_id' => $current === null ? null : (string) $current,
        ];
    }

    public static function followRequests(int $profileId): int
    {
        return min(self::DEFAULT_LIMIT, FollowRequest::whereFollowingId($profileId)->count());
    }

    /**
     * @return array{primary: int, requests: int}
     */
    public static function messages(User $user): array
    {
        $service = app(DirectMessageService::class);

        if (! $service->canUseDirectMessages($user)) {
            return ['primary' => 0, 'requests' => 0];
        }

        return $service->unreadCounts((int) $user->profile_id);
    }

    /**
     * @return array{notifications: int, invites: int}
     */
    public static function groups(int $profileId): array
    {
        if (! config_cache('groups.enabled')) {
            return ['notifications' => 0, 'invites' => 0];
        }

        return GroupNotificationService::counts($profileId);
    }

    protected static function notificationMarker(int $profileId): ?int
    {
        $current = self::currentMarker($profileId);

        if ($current === null) {
            MarkerService::set($profileId, 'notifications', (string) (int) Notification::whereProfileId($profileId)->max('id'));
        }

        return $current;
    }

    protected static function currentMarker(int $profileId): ?int
    {
        $marker = MarkerService::get($profileId, 'notifications');

        return is_array($marker) && isset($marker['last_read_id']) && is_numeric($marker['last_read_id'])
            ? (int) $marker['last_read_id']
            : null;
    }
}
