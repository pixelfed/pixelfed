<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\Notification;
use App\Models\Profile;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\CircleFederationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class CircleService
{
    public const MEMBERS_KEY = 'pf:circles:members:v1:';

    public const CIRCLE_KEY = 'pf:circles:circle:v1:';

    public const CACHE_TTL = 86400;

    public const SCOPE = 'circle';

    public const PUBLIC_SCOPE = 'circle_public';

    public const SCOPES = [self::SCOPE, self::PUBLIC_SCOPE];

    public const VISIBILITY = 'direct';

    public const ADDED_ACTION = 'circle_added';

    public const LEFT_ACTION = 'circle_left';

    public const MAX_OWNED = 50;

    public const NAME_MAX = 60;

    public const PREVIEW_AVATARS = 3;

    public static function enabled(): bool
    {
        return GatedConversationService::enabled();
    }

    public static function memberIds(int|string|null $circleId): array
    {
        if (! is_numeric($circleId) || (int) $circleId < 1) {
            return [];
        }

        return Cache::remember(self::MEMBERS_KEY.(int) $circleId, self::CACHE_TTL, function () use ($circleId) {
            return CircleProfile::query()
                ->where('circle_id', (int) $circleId)
                ->orderBy('id')
                ->limit(Circle::MAX_MEMBERS)
                ->pluck('profile_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        });
    }

    public static function isMember(int|string|null $circleId, int|string|null $profileId): bool
    {
        return is_numeric($profileId) && in_array((int) $profileId, self::memberIds($circleId), true);
    }

    public static function forget(int|string|null $circleId): void
    {
        if (is_numeric($circleId)) {
            Cache::forget(self::MEMBERS_KEY.(int) $circleId);
            Cache::forget(self::CIRCLE_KEY.(int) $circleId);
        }
    }

    public static function forgetCircle(int|string|null $circleId): void
    {
        if (is_numeric($circleId)) {
            Cache::forget(self::CIRCLE_KEY.(int) $circleId);
        }
    }

    public static function circle(int|string|null $circleId): ?array
    {
        if (! is_numeric($circleId) || (int) $circleId < 1) {
            return null;
        }

        $value = Cache::remember(self::CIRCLE_KEY.(int) $circleId, self::CACHE_TTL, function () use ($circleId) {
            $circle = Circle::query()->find((int) $circleId);

            return $circle ? [
                'id' => (int) $circle->id,
                'profile_id' => (int) $circle->profile_id,
                'name' => (string) $circle->name,
                'remote_url' => $circle->remote_url,
                'local' => $circle->isLocal(),
                'members_count' => (int) $circle->members_count,
            ] : false;
        });

        return is_array($value) ? $value : null;
    }

    public static function isScope(mixed $scope): bool
    {
        return in_array($scope, self::SCOPES, true);
    }

    public static function eligible(Profile $profile): bool
    {
        if ($profile->status !== null) {
            return false;
        }

        return $profile->domain === null || CapabilityService::supportsGatedConversations($profile->domain);
    }

    public static function canView(?array $circle, string $scope, int $ownerId, ?int $viewerId): bool
    {
        if ($viewerId !== null && $viewerId === $ownerId) {
            return true;
        }

        if (! $circle) {
            return false;
        }

        if ($scope === self::PUBLIC_SCOPE && $circle['local']) {
            return true;
        }

        return $viewerId !== null && self::isMember($circle['id'], $viewerId);
    }

    public static function canInteract(?array $circle, int $ownerId, ?int $viewerId): bool
    {
        if ($viewerId === null) {
            return false;
        }

        return $viewerId === $ownerId || ($circle !== null && self::isMember($circle['id'], $viewerId));
    }

    public static function postCircle(int|string|null $statusId): ?array
    {
        $conversation = GatedConversationService::get($statusId);

        return $conversation && $conversation['circle_id'] ? self::circle($conversation['circle_id']) : null;
    }

    public static function viewable(int|string|null $statusId, ?int $viewerId, bool $mastodon = false): ?array
    {
        $conversation = GatedConversationService::get($statusId);

        if (! $conversation || ! $conversation['circle_id']) {
            return null;
        }

        $entity = $mastodon ? StatusService::getMastodonCircle($statusId) : StatusService::getCircle($statusId);
        $scope = $entity['visibility'] ?? null;

        if (! $entity || ! self::isScope($scope)) {
            return null;
        }

        $circle = self::circle($conversation['circle_id']);

        if (! self::canView($circle, $scope, (int) $conversation['profile_id'], $viewerId)) {
            return null;
        }

        $canInteract = self::canInteract($circle, (int) $conversation['profile_id'], $viewerId);

        if (! $canInteract && ($viewerId === null ? data_get($entity, 'account.locked') : ! StatusService::canView($entity, $viewerId))) {
            return null;
        }

        return self::present($entity, $circle, $scope, $canInteract);
    }

    public static function interactable(int|string|null $statusId, int $viewerId, bool $mastodon = false): ?array
    {
        $entity = self::viewable($statusId, $viewerId, $mastodon);
        $conversation = $entity ? GatedConversationService::get($statusId) : null;

        if (! $conversation || ! self::canInteract(self::circle($conversation['circle_id']), (int) $conversation['profile_id'], $viewerId)) {
            return null;
        }

        return $entity;
    }

    public static function rendered(int|string|null $statusId, bool $mastodon = false): ?array
    {
        $conversation = GatedConversationService::get($statusId);

        return $conversation ? self::viewable($statusId, (int) $conversation['profile_id'], $mastodon) : null;
    }

    public static function present(array $entity, ?array $circle, string $scope, bool $canInteract = false): array
    {
        $entity['visibility'] = $scope === self::PUBLIC_SCOPE ? 'unlisted' : 'private';
        $entity['circle'] = $circle ? [
            'id' => (string) $circle['id'],
            'name' => $circle['name'],
            'audience' => $scope === self::PUBLIC_SCOPE ? 'everyone' : 'members',
            'can_interact' => $canInteract,
        ] : null;

        return $entity;
    }

    public static function presentCircle(Circle $circle, ?int $viewerId): array
    {
        $membership = $viewerId !== null && $viewerId !== (int) $circle->profile_id
            ? CircleProfile::query()->where('circle_id', $circle->id)->where('profile_id', $viewerId)->first()
            : null;

        return [
            'id' => (string) $circle->id,
            'name' => (string) $circle->name,
            'owner' => AccountService::get($circle->profile_id, true),
            'members_count' => (int) $circle->members_count,
            'avatars' => self::avatars($circle),
            'is_owner' => $viewerId !== null && $viewerId === (int) $circle->profile_id,
            'muted' => $membership?->muted_at !== null,
            'local' => $circle->isLocal(),
            'last_status_at' => $circle->last_status_at?->toIso8601String(),
            'created_at' => $circle->created_at?->toIso8601String(),
        ];
    }

    public static function avatars(Circle $circle): array
    {
        $ids = [(int) $circle->profile_id, ...array_slice(self::memberIds($circle->id), 0, self::PREVIEW_AVATARS - 1)];

        return array_values(array_filter(array_map(
            fn (int $id) => AccountService::get($id, true)['avatar'] ?? null,
            $ids
        )));
    }

    public static function members(Circle $circle): array
    {
        return array_values(array_filter(array_map(
            fn (int $id) => AccountService::get($id, true),
            self::memberIds($circle->id)
        )));
    }

    public static function create(Profile $owner, string $name): Circle
    {
        return Circle::create([
            'profile_id' => $owner->id,
            'name' => $name,
            'scope' => 'private',
            'active' => true,
            'members_count' => 0,
        ]);
    }

    public static function rename(Circle $circle, string $name): Circle
    {
        $circle->name = $name;
        $circle->save();

        CircleFederationService::sendUpdate($circle);

        return $circle;
    }

    public static function destroy(Circle $circle): void
    {
        CircleFederationService::sendDelete($circle);
        self::purge($circle);
    }

    public static function purge(Circle $circle): void
    {
        Notification::query()
            ->where('item_type', Circle::class)
            ->where('item_id', $circle->id)
            ->cursor()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->forceDeleteQuietly();
            });

        CircleProfile::query()->where('circle_id', $circle->id)->get()->each->delete();
        $circle->delete();
        self::forget($circle->id);
    }

    public static function purgeProfile(int $profileId): void
    {
        Circle::query()->where('profile_id', $profileId)->get()->each(fn (Circle $circle) => self::purge($circle));

        CircleProfile::query()
            ->where('profile_id', $profileId)
            ->get()
            ->groupBy('circle_id')
            ->each(function ($memberships, $circleId) {
                $memberships->each->delete();
                $circle = Circle::query()->find($circleId);

                if (! $circle) {
                    return;
                }

                if (! $circle->isLocal() && ! self::hasLocalMembers($circle)) {
                    self::purge($circle);

                    return;
                }

                self::recount($circle);
            });
    }

    public static function blockedBetween(int $ownerId, int $memberId): bool
    {
        return in_array($memberId, array_map('intval', (array) UserFilterService::blocks($ownerId)), true)
            || in_array($ownerId, array_map('intval', (array) UserFilterService::blocks($memberId)), true);
    }

    public static function add(Circle $circle, Profile $member): bool
    {
        if (
            (int) $member->id === (int) $circle->profile_id
            || ! self::eligible($member)
            || self::blockedBetween((int) $circle->profile_id, (int) $member->id)
        ) {
            return false;
        }

        if (self::isMember($circle->id, $member->id)) {
            return true;
        }

        if (self::count($circle) >= Circle::MAX_MEMBERS) {
            return false;
        }

        CircleProfile::query()->firstOrCreate(
            ['circle_id' => $circle->id, 'profile_id' => $member->id],
            ['owner_id' => $circle->profile_id]
        );

        self::recount($circle);

        if (! $circle->isLocal()) {
            return true;
        }

        if ($member->domain === null) {
            NotificationService::firstOrCreateNotification($member->id, $circle->profile_id, self::ADDED_ACTION, $circle->id, Circle::class);
        } else {
            CircleFederationService::sendAdd($circle, $member);
        }

        return true;
    }

    public static function removeMember(Circle $circle, Profile $member): void
    {
        $memberships = CircleProfile::query()
            ->where('circle_id', $circle->id)
            ->where('profile_id', $member->id)
            ->get();

        if ($memberships->isEmpty()) {
            return;
        }

        $memberships->each->delete();
        self::recount($circle);
        self::dropNotifications($circle, $member->id, self::ADDED_ACTION);

        if ($circle->isLocal() && $member->domain !== null) {
            CircleFederationService::sendRemove($circle, $member);
        }
    }

    public static function leave(Circle $circle, Profile $member): bool
    {
        if (! self::dropMembership($circle, $member)) {
            return false;
        }

        if ($circle->isLocal()) {
            NotificationService::firstOrCreateNotification($circle->profile_id, $member->id, self::LEFT_ACTION, $circle->id, Circle::class);
        } elseif ($member->domain === null) {
            CircleFederationService::sendLeave($circle, $member);
        }

        return true;
    }

    public static function onBlock(int $blockerId, int $blockedId): void
    {
        if ($blockerId === $blockedId) {
            return;
        }

        $blocker = Profile::query()->find($blockerId);
        $blocked = Profile::query()->find($blockedId);

        if (! $blocker || ! $blocked) {
            return;
        }

        self::sharedCircles($blockerId, $blockedId)->each(fn (Circle $circle) => self::removeMember($circle, $blocked));

        self::sharedCircles($blockedId, $blockerId)->each(function (Circle $circle) use ($blocker) {
            if (self::dropMembership($circle, $blocker) && ! $circle->isLocal() && $blocker->domain === null) {
                CircleFederationService::sendLeave($circle, $blocker);
            }
        });
    }

    public static function mute(Circle $circle, Profile $member, bool $muted): bool
    {
        $membership = CircleProfile::query()
            ->where('circle_id', $circle->id)
            ->where('profile_id', $member->id)
            ->first();

        if (! $membership) {
            return false;
        }

        $membership->muted_at = $muted ? ($membership->muted_at ?? now()) : null;
        $membership->save();

        return true;
    }

    public static function posted(int|string|null $circleId): void
    {
        if (is_numeric($circleId)) {
            Circle::query()->whereKey((int) $circleId)->toBase()->update(['last_status_at' => now()]);
        }
    }

    public static function count(Circle $circle): int
    {
        return CircleProfile::query()->where('circle_id', $circle->id)->count();
    }

    public static function recount(Circle $circle): void
    {
        $circle->members_count = self::count($circle);
        $circle->save();
        self::forget($circle->id);
    }

    private static function dropMembership(Circle $circle, Profile $member): bool
    {
        $memberships = CircleProfile::query()
            ->where('circle_id', $circle->id)
            ->where('profile_id', $member->id)
            ->get();

        if ($memberships->isEmpty()) {
            return false;
        }

        $memberships->each->delete();
        self::recount($circle);
        self::dropNotifications($circle, $member->id, self::ADDED_ACTION);

        return true;
    }

    /**
     * @return Collection<int, Circle>
     */
    private static function sharedCircles(int $ownerId, int $memberId): Collection
    {
        return Circle::query()
            ->where('profile_id', $ownerId)
            ->whereIn('id', CircleProfile::query()->where('profile_id', $memberId)->select('circle_id'))
            ->get();
    }

    private static function hasLocalMembers(Circle $circle): bool
    {
        return CircleProfile::query()
            ->where('circle_id', $circle->id)
            ->whereIn('profile_id', Profile::query()->whereNull('domain')->select('id'))
            ->exists();
    }

    private static function dropNotifications(Circle $circle, int $profileId, string $action): void
    {
        Notification::query()
            ->where('profile_id', $profileId)
            ->where('action', $action)
            ->where('item_type', Circle::class)
            ->where('item_id', $circle->id)
            ->cursor()
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->forceDeleteQuietly();
            });
    }
}
