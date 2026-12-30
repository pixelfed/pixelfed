<?php

namespace App\Services\Groups;

use App\Models\GroupLikeDigest;
use App\Models\GroupMember;
use App\Models\GroupNotificationMute;
use App\Models\Profile;
use App\Models\UserSetting;
use App\Services\UserFilterService;
use Illuminate\Support\Facades\Cache;

class GroupNotificationPreferences
{
    public const string SETTING = 'group_notifications_off';

    public const array TYPES = [
        'likes', 'comment_likes', 'comments', 'replies', 'mentions', 'stories',
        'busy', 'threads', 'pins',
        'invites', 'approvals', 'accepted', 'removals',
        'requests', 'reports', 'milestones',
    ];

    public const array GROUP_TYPES = ['likes', 'comments', 'replies', 'mentions', 'threads', 'busy', 'pins', 'posts'];

    public const array STAFF_TYPES = ['requests', 'reports', 'milestones'];

    public const array STEADY_TYPES = ['invites', 'approvals', 'accepted', 'removals', 'requests', 'reports', 'milestones'];

    public const array REPLY_TYPES = ['comments', 'replies', 'mentions'];

    public const array SCOPES = ['comment_likes' => 'likes'];

    public const array LEVELS = ['everything', 'default', 'replies', 'off', 'custom'];

    public const array LIKE_MODES = ['bundled', 'daily'];

    public const array ACTIONS = [
        'group:like' => 'likes',
        'group:like:summary' => 'likes',
        'group:comment:like' => 'comment_likes',
        'group:comment' => 'comments',
        'group:reply' => 'replies',
        'group:mention' => 'mentions',
        'group:thread' => 'threads',
        'group:busy' => 'busy',
        'group:pin' => 'pins',
        'group:invite' => 'invites',
        'group:invite:accepted' => 'accepted',
        'group:join:approved' => 'approvals',
        'group:role' => 'approvals',
        'group:removed' => 'removals',
        'group:join:request' => 'requests',
        'group:report' => 'reports',
        'group:milestone' => 'milestones',
        'group:post' => 'posts',
        'group:story' => 'stories',
    ];

    private const string KEY = 'pf:groups:notify-prefs:v2:';

    /**
     * @return array{off: array<int, string>, daily: bool, local: bool}
     */
    public static function prefs(int $profileId): array
    {
        return Cache::remember(self::KEY.$profileId, 86400, function () use ($profileId) {
            $userId = Profile::query()->whereKey($profileId)->whereNull('domain')->value('user_id');
            $other = $userId ? UserSetting::query()->where('user_id', $userId)->value('other') : null;
            $other = is_string($other) ? json_decode($other, true) : $other;
            $off = is_array($other) && is_array($other[self::SETTING] ?? null) ? $other[self::SETTING] : [];

            return [
                'off' => array_values(array_intersect(self::TYPES, $off)),
                'daily' => GroupLikeDigest::query()->whereKey($profileId)->exists(),
                'local' => $userId !== null,
            ];
        });
    }

    /**
     * @return array<string, bool>
     */
    public static function defaults(int $profileId): array
    {
        $off = self::prefs($profileId)['off'];

        return collect(self::TYPES)->mapWithKeys(fn (string $type) => [$type => ! in_array($type, $off, true)])->all();
    }

    public static function likeMode(int $profileId): string
    {
        return self::prefs($profileId)['daily'] ? 'daily' : 'bundled';
    }

    /**
     * @param  array<string, bool>  $types
     */
    public static function update(int $profileId, array $types, ?string $likeMode = null): void
    {
        $userId = Profile::query()->whereKey($profileId)->whereNull('domain')->value('user_id');

        if (! $userId) {
            return;
        }

        if ($types !== []) {
            $settings = UserSetting::query()->firstOrCreate(['user_id' => $userId]);
            $other = is_array($settings->other) ? $settings->other : [];
            $off = array_flip(array_intersect(self::TYPES, (array) ($other[self::SETTING] ?? [])));

            foreach ($types as $type => $on) {
                if (! in_array($type, self::TYPES, true)) {
                    continue;
                }
                if ($on) {
                    unset($off[$type]);
                } else {
                    $off[$type] = true;
                }
            }

            $other[self::SETTING] = array_values(array_intersect(self::TYPES, array_keys($off)));
            $settings->other = $other;
            $settings->save();
        }

        if ($likeMode === 'daily') {
            GroupLikeDigest::query()->firstOrCreate(['profile_id' => $profileId], ['sent_at' => now()]);
        } elseif ($likeMode === 'bundled') {
            GroupLikeDigest::query()->whereKey($profileId)->delete();
        }

        self::forget($profileId);
    }

    public static function forget(int $profileId): void
    {
        Cache::forget(self::KEY.$profileId);
    }

    /**
     * @return array{level: string, types: array<string, bool>}
     */
    public static function forGroup(int $profileId, int $groupId, ?GroupMember $member = null): array
    {
        $member ??= GroupMember::query()
            ->where('group_id', $groupId)
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->first(['id', 'notify_level', 'notify_types']);

        $level = in_array($member?->notify_level, self::LEVELS, true) ? $member->notify_level : 'default';

        return ['level' => $level, 'types' => self::groupTypes($profileId, $level, $member?->notify_types)];
    }

    /**
     * @param  array<string, mixed>|null  $custom
     * @return array<string, bool>
     */
    public static function groupTypes(int $profileId, string $level, ?array $custom = null): array
    {
        $types = [];

        foreach (self::GROUP_TYPES as $type) {
            $types[$type] = self::groupAllows($profileId, $level, $custom, $type);
        }

        return $types;
    }

    /**
     * @param  array<string, mixed>|null  $custom
     */
    public static function groupAllows(int $profileId, string $level, ?array $custom, string $type): bool
    {
        $scope = self::SCOPES[$type] ?? $type;
        $base = $type === 'posts' ? false : (self::defaults($profileId)[$type] ?? true);

        return match ($level) {
            'everything' => $type === 'posts' ? true : $base,
            'replies' => in_array($scope, self::REPLY_TYPES, true) && $base,
            'off' => false,
            'custom' => is_bool($custom[$scope] ?? null) ? ($custom[$scope] && ($scope === $type || $base)) : $base,
            default => $base,
        };
    }

    /**
     * @param  array<string, mixed>  $types
     */
    public static function setGroup(GroupMember $member, string $level, array $types = []): void
    {
        $member->notify_level = $level === 'default' ? null : $level;
        $member->notify_types = $level === 'custom'
            ? collect(self::GROUP_TYPES)->mapWithKeys(fn (string $type) => [$type => (bool) ($types[$type] ?? self::groupTypes((int) $member->profile_id, 'default')[$type])])->all()
            : null;
        $member->save();
    }

    public static function muted(int $profileId, int $postId): bool
    {
        return GroupNotificationMute::query()->where('profile_id', $profileId)->where('post_id', $postId)->exists();
    }

    public static function allows(int $profileId, int $actorId, string $action, ?int $groupId = null, ?int $postId = null): bool
    {
        $type = self::ACTIONS[$action] ?? null;

        if ($type === null) {
            return true;
        }

        if (! self::prefs($profileId)['local']) {
            return false;
        }

        if (in_array($type, self::STEADY_TYPES, true)) {
            return self::defaults($profileId)[$type] ?? true;
        }

        if (in_array($actorId, array_map('intval', UserFilterService::mutes($profileId)), true)
            || in_array($actorId, array_map('intval', UserFilterService::blocks($profileId)), true)) {
            return false;
        }

        if ($postId && self::muted($profileId, $postId)) {
            return false;
        }

        if ($groupId === null) {
            return $type === 'posts' ? false : (self::defaults($profileId)[$type] ?? true);
        }

        $member = GroupMember::query()
            ->where('group_id', $groupId)
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->first(['id', 'notify_level', 'notify_types']);
        $level = in_array($member?->notify_level, self::LEVELS, true) ? (string) $member->notify_level : 'default';

        return self::groupAllows($profileId, $level, $member?->notify_types, $type);
    }

    /**
     * @return array<int, int>
     */
    public static function quietGroups(int $profileId, string $type): array
    {
        return GroupMember::query()
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->whereIn('notify_level', ['replies', 'off', 'custom'])
            ->get(['id', 'group_id', 'notify_level', 'notify_types'])
            ->filter(fn (GroupMember $member) => ! self::groupAllows($profileId, (string) $member->notify_level, $member->notify_types, $type))
            ->map(fn (GroupMember $member) => (int) $member->group_id)
            ->values()
            ->all();
    }
}
