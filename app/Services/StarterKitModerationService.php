<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use Illuminate\Support\Carbon;

class StarterKitModerationService
{
    public const string HIDDEN = 'starter_kit:hidden';

    public const string SENSITIVE = 'starter_kit:sensitive';

    public const string REMOVED = 'starter_kit:removed';

    public const string PICKED = 'starter_kit:picked';

    public const array ACTIONS = [self::HIDDEN, self::SENSITIVE, self::REMOVED, self::PICKED];

    public const string TYPE = 'starter_kit_staff';

    public static function hide(StarterKit $kit): void
    {
        if ($kit->hidden_at) {
            return;
        }

        StarterKitFederationService::kitRemoved($kit, []);

        $kit->hidden_at = Carbon::now();
        $kit->save();

        StarterKitPickService::drop($kit->id);
        StarterKitReportService::close($kit, 'hidden');
        self::notify($kit, self::HIDDEN);
    }

    public static function unhide(StarterKit $kit): void
    {
        if (! $kit->hidden_at) {
            return;
        }

        $since = $kit->hidden_at;
        $kit->hidden_at = null;
        $kit->save();

        StarterKitFederationService::kitAdded($kit);

        StarterKitItem::query()
            ->with(['profile', 'kit'])
            ->where('starter_kit_id', $kit->id)
            ->where('state', StarterKitItem::STATE_PENDING)
            ->where('created_at', '>=', $since)
            ->get()
            ->filter(fn (StarterKitItem $item) => $item->profile && $item->profile->domain !== null)
            ->each(fn (StarterKitItem $item) => StarterKitFederationService::requestFeature($item));
    }

    public static function markSensitive(StarterKit $kit): void
    {
        if ($kit->staff_sensitive) {
            return;
        }

        $kit->sensitive = true;
        $kit->staff_sensitive = true;
        $kit->save();

        StarterKitPickService::drop($kit->id);
        StarterKitReportService::close($kit, 'sensitive');
        StarterKitFederationService::kitUpdated($kit);
        self::notify($kit, self::SENSITIVE);
    }

    public static function unmarkSensitive(StarterKit $kit): void
    {
        if (! $kit->staff_sensitive) {
            return;
        }

        $kit->staff_sensitive = false;
        $kit->sensitive = (bool) $kit->remote_sensitive;
        $kit->save();

        StarterKitFederationService::kitUpdated($kit);
    }

    public static function remove(StarterKit $kit): void
    {
        StarterKitPickService::drop($kit->id);
        StarterKitReportService::close($kit, 'removed');
        self::notify($kit, self::REMOVED);
        StarterKitService::destroy($kit);
    }

    public static function notify(StarterKit $kit, string $action): void
    {
        $ownerId = (int) $kit->profile_id;

        if (! Profile::query()->whereKey($ownerId)->whereNull('domain')->whereNull('status')->exists()) {
            return;
        }

        Notification::query()
            ->where('profile_id', $ownerId)
            ->where('item_type', StarterKit::class)
            ->where('item_id', $kit->id)
            ->where('action', $action)
            ->get()
            ->each(function (Notification $old) use ($ownerId) {
                NotificationService::del($ownerId, $old->id);
                $old->delete();
            });

        $notification = new Notification;
        $notification->profile_id = $ownerId;
        $notification->actor_id = $ownerId;
        $notification->action = $action;
        $notification->item_type = StarterKit::class;
        $notification->item_id = $kit->id;
        $notification->message = mb_substr((string) $kit->name, 0, 256);
        $notification->save();

        NotificationService::setNotification($notification);
        NotificationService::set($ownerId, $notification->id);
    }

    /**
     * @return array{action: string, id: string|null, name: string, url: string|null, current: bool, server: string}|null
     */
    public static function present(Notification $notification): ?array
    {
        $action = match ($notification->action) {
            self::HIDDEN => 'hidden',
            self::SENSITIVE => 'sensitive',
            self::REMOVED => 'removed',
            self::PICKED => 'picked',
            default => null,
        };

        if ($action === null) {
            return null;
        }

        if ($action === 'removed') {
            return [
                'action' => $action,
                'id' => null,
                'name' => (string) $notification->message,
                'url' => null,
                'current' => true,
                'server' => (string) config('pixelfed.domain.app'),
            ];
        }

        $kit = StarterKit::query()->find($notification->item_id);

        if (! $kit instanceof StarterKit) {
            return null;
        }

        return [
            'action' => $action,
            'id' => (string) $kit->id,
            'name' => (string) $kit->name,
            'url' => $kit->url(),
            'current' => match ($action) {
                'hidden' => $kit->hidden_at !== null,
                'sensitive' => (bool) $kit->staff_sensitive,
                default => StarterKitPickService::picked($kit->id),
            },
            'server' => (string) config('pixelfed.domain.app'),
        ];
    }
}
