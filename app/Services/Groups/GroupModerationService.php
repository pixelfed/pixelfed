<?php

namespace App\Services\Groups;

use App\Jobs\GroupsPipeline\RemoveMemberContentPipeline;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupInvitation;
use App\Models\GroupLimit;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\GroupService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class GroupModerationService
{
    const MAX_PINS = 5;

    const PINNED_LAYOUTS = ['shelf', 'full', 'lines'];

    const RANKS = ['member' => 0, 'moderator' => 1, 'admin' => 2, 'founder' => 3];

    public static function pinnedLayout(Group $group): string
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $layout = $metadata['pinned_layout'] ?? null;

        return is_string($layout) && in_array($layout, self::PINNED_LAYOUTS, true) ? $layout : self::PINNED_LAYOUTS[0];
    }

    /**
     * @return Collection<int, GroupPost>
     */
    public static function pinned(Group $group): Collection
    {
        return GroupPost::query()
            ->where('group_id', $group->id)
            ->whereNotNull('pinned_at')
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->orderByDesc('pinned_at')
            ->limit(self::MAX_PINS)
            ->get();
    }

    public static function pin(Group $group, GroupPost $post, int $actorId): bool
    {
        if ($post->pinned_at) {
            return true;
        }

        $count = GroupPost::query()->where('group_id', $group->id)->whereNotNull('pinned_at')->count();

        if ($count >= self::MAX_PINS) {
            return false;
        }

        $post->pinned_at = Carbon::now();
        $post->saveQuietly();

        self::touch($group, $post);
        self::log($group, $actorId, 'group:status:pinned', $post);

        return true;
    }

    public static function unpin(Group $group, GroupPost $post, int $actorId): bool
    {
        if (! $post->pinned_at) {
            return false;
        }

        $post->pinned_at = null;
        $post->saveQuietly();

        self::touch($group, $post);
        self::log($group, $actorId, 'group:status:unpinned', $post);

        return true;
    }

    public static function lock(Group $group, GroupPost $post, int $actorId, bool $locked): bool
    {
        if ((bool) $post->comments_disabled === $locked) {
            return false;
        }

        $post->comments_disabled = (int) $locked;
        $post->saveQuietly();

        self::touch($group, $post);
        self::log($group, $actorId, $locked ? 'group:status:locked' : 'group:status:unlocked', $post);

        return true;
    }

    public static function role(Group $group, int $profileId): ?string
    {
        $role = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->value('role');

        return is_string($role) ? $role : null;
    }

    public static function outranks(Group $group, int $actorId, int $targetId): bool
    {
        if ($actorId === $targetId) {
            return false;
        }

        $actor = self::RANKS[self::role($group, $actorId) ?? ''] ?? -1;
        $target = self::role($group, $targetId);

        if ($target === 'founder') {
            return false;
        }

        return $actor >= self::RANKS['moderator'] && $actor > (self::RANKS[$target ?? ''] ?? -1);
    }

    /**
     * @return array{0: GroupBlock, 1: GroupMember|null}
     */
    public static function block(Group $group, Profile $target, int $actorId, ?string $reason, bool $removeContent): array
    {
        $member = GroupMember::query()->where('group_id', $group->id)->where('profile_id', $target->id)->first();
        $block = GroupBlock::whereGroupId($group->id)->whereProfileId($target->id)->whereIsUser(true)->first();

        if (! $block) {
            $block = new GroupBlock;
            $block->group_id = $group->id;
            $block->admin_id = $actorId;
            $block->profile_id = $target->id;
            $block->name = $target->username;
            $block->reason = $reason !== null && trim($reason) !== '' ? mb_substr(strip_tags($reason), 0, 255) : null;
            $block->is_user = 1;
            $block->moderated = 0;
            $block->save();
        }

        if ($member) {
            $member->delete();
            GroupLimit::whereGroupId($group->id)->whereProfileId($target->id)->delete();
            GroupService::clearInteractionLimits($group->id, $target->id);
            GroupService::delSelf($group->id, $target->id);
        }

        GroupInvitation::whereGroupId($group->id)->whereToProfileId($target->id)->delete();
        GroupNotificationService::forget('group:invite', (int) $group->id, Group::class, null, (int) $target->id);
        GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class, (int) $target->id);
        GroupService::del($group->id);
        GroupService::log(
            (string) $group->id,
            (string) $actorId,
            'group:block:user',
            ['profile_id' => (string) $target->id, 'removed_content' => $removeContent],
            GroupBlock::class,
            (string) $block->id
        );

        if ($removeContent) {
            RemoveMemberContentPipeline::dispatch((int) $group->id, (int) $target->id, $actorId)->onQueue('groups');
        }

        return [$block, $member];
    }

    public static function unblock(Group $group, GroupBlock $block, int $actorId): void
    {
        GroupService::log(
            (string) $group->id,
            (string) $actorId,
            'group:unblock:user',
            ['profile_id' => (string) $block->profile_id],
            GroupBlock::class,
            (string) $block->id
        );

        $block->delete();
        GroupService::del($group->id);
    }

    protected static function touch(Group $group, GroupPost $post): void
    {
        GroupApiService::forgetPost($group->id, $post->id);
        GroupApiService::del($group->id);
    }

    protected static function log(Group $group, int $actorId, string $type, GroupPost $post): void
    {
        GroupService::log(
            (string) $group->id,
            (string) $actorId,
            $type,
            ['status_id' => (string) $post->id, 'profile_id' => (string) $post->profile_id],
            GroupPost::class,
            (string) $post->id
        );
    }
}
