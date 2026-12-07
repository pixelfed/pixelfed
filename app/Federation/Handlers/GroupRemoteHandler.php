<?php

namespace App\Federation\Handlers;

use App\Jobs\GroupsPipeline\RemoteGroupSyncPipeline;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupImageCopyService;
use App\Services\Groups\GroupRemoteService;
use App\Services\GroupService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;

class GroupRemoteHandler
{
    const TYPES = ['Accept', 'Reject', 'Announce', 'Update', 'Delete', 'Add', 'Remove'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function route(array $payload): ?Group
    {
        if (! in_array($payload['type'] ?? null, self::TYPES, true) || ! GroupFederationService::remote()) {
            return null;
        }

        $actor = GroupContentHandler::id($payload['actor'] ?? null);

        if ($actor === null) {
            return null;
        }

        return Group::query()->where('local', false)->where('remote_url', $actor)->whereNull('status')->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function handle(Group $group, array $payload): bool
    {
        $object = $payload['object'] ?? null;

        return match ($payload['type']) {
            'Accept', 'Reject' => self::answer($group, $payload['type'], $object),
            'Update' => self::updateGroup($group, $object),
            'Delete' => self::deleteGroup($group, $object) || self::deleteFromWall($group, $object),
            'Announce' => self::announce($group, $object),
            'Add', 'Remove' => self::wall($group, $payload, $payload['type'] === 'Add'),
            default => false,
        };
    }

    public static function actorDeleted(string $actor): bool
    {
        $group = Group::query()->where('local', false)->where('remote_url', $actor)->whereNull('status')->first();

        return $group !== null && self::deleteGroup($group, $actor);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function wall(Group $group, array $payload, bool $added): bool
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $wall = is_string($metadata['wall'] ?? null) ? $metadata['wall'] : null;

        if ($wall === null || GroupContentHandler::id($payload['target'] ?? null) !== $wall) {
            return false;
        }

        if (! $added) {
            self::remove($group, $payload['object'] ?? null);

            return true;
        }

        if (! GroupRemoteService::hasLocalMembers($group, ! $group->is_private)) {
            return true;
        }

        $object = $payload['object'] ?? null;

        if (is_string($object)) {
            $object = GroupRemoteService::fetch($object);
        }

        if (! is_array($object) || (isset($object['target']) && GroupContentHandler::id($object['target']) !== $wall)) {
            return true;
        }

        GroupRemoteService::ingest($group, $object);
        GroupApiService::del($group->id);

        return true;
    }

    protected static function deleteFromWall(Group $group, mixed $object): bool
    {
        $id = GroupContentHandler::id($object);

        if ($id === null || ! GroupRemoteService::locate($group, $id)) {
            return false;
        }

        self::remove($group, $id);

        return true;
    }

    protected static function answer(Group $group, string $type, mixed $object): bool
    {
        $id = GroupContentHandler::id($object);
        $member = $id !== null
            ? GroupMember::query()->where('group_id', $group->id)->where('activity_id', $id)->first()
            : null;

        if (! $member && is_array($object)) {
            $profile = self::localProfile($object['actor'] ?? null);
            $member = $profile ? GroupMember::query()->where('group_id', $group->id)->where('profile_id', $profile->id)->first() : null;
        }

        if (! $member) {
            return false;
        }

        if ($type === 'Accept') {
            if ($member->join_request) {
                $member->join_request = 0;
                $member->approved_at = Carbon::now()->toDateTimeString();
                $member->rejected_at = null;
                $member->save();
                GroupService::log((string) $group->id, (string) $member->profile_id, 'group:joined', null, GroupMember::class, (string) $member->id);

                if ($group->is_private) {
                    RemoteGroupSyncPipeline::dispatch((int) $group->id, true)->onQueue('groups');
                }

                GroupImageCopyService::queueGroup($group);
            }
        } elseif ($member->join_request) {
            $member->rejected_at = Carbon::now()->toDateTimeString();
            $member->save();
        } else {
            $member->delete();
        }

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $member->profile_id);

        return true;
    }

    protected static function updateGroup(Group $group, mixed $object): bool
    {
        if (is_array($object) && GroupContentHandler::id($object) === $group->remote_url) {
            GroupRemoteService::upsert($object);

            return true;
        }

        return false;
    }

    protected static function deleteGroup(Group $group, mixed $object): bool
    {
        if (GroupContentHandler::id($object) !== $group->remote_url) {
            return false;
        }

        $group->status = 'remote-deleted';
        $group->save();
        GroupService::del($group->id);

        return true;
    }

    protected static function announce(Group $group, mixed $object): bool
    {
        if (! GroupRemoteService::hasLocalMembers($group, ! $group->is_private)) {
            return false;
        }

        if (is_string($object)) {
            $object = GroupRemoteService::fetch($object);
        }

        if (! is_array($object)) {
            return true;
        }

        $type = $object['type'] ?? null;

        if (in_array($type, GroupContentHandler::OBJECT_TYPES, true)) {
            GroupRemoteService::ingest($group, $object);

            return true;
        }

        $inner = $object['object'] ?? null;

        switch ($type) {
            case 'Create':
                if (is_string($inner)) {
                    $inner = GroupRemoteService::fetch($inner);
                }
                if (is_array($inner)) {
                    GroupRemoteService::ingest($group, $inner);
                }
                break;
            case 'Update':
                self::update($group, $inner);
                break;
            case 'Delete':
                GroupContentHandler::id($inner) === $group->remote_url
                    ? self::deleteGroup($group, $inner)
                    : self::remove($group, $inner);
                break;
            case 'Like':
                self::like($group, $object, true);
                break;
            case 'Undo':
                self::undo($group, $inner);
                break;
            case 'Lock':
                self::lock($group, $inner, true);
                break;
            case 'Add':
            case 'Remove':
                self::feature($group, $object, $type === 'Add');
                break;
            case 'Block':
                self::block($group, $object, true);
                break;
        }

        GroupApiService::del($group->id);

        return true;
    }

    protected static function update(Group $group, mixed $inner): void
    {
        $object = is_array($inner) ? GroupRemoteService::verified($group, $inner) : null;
        $target = $object ? GroupRemoteService::locate($group, (string) GroupContentHandler::id($object)) : null;
        $author = $object ? GroupRemoteService::author($object) : null;

        if (! $target || ! $author) {
            return;
        }

        $item = $target['comment'] ?? $target['post'];

        if ((int) $item->profile_id !== (int) $author->id) {
            return;
        }

        $target['comment']
            ? GroupContentHandler::applyCommentUpdate($group, $target['comment'], $author, $object)
            : GroupContentHandler::applyPostUpdate($group, $target['post'], $author, $object);
    }

    protected static function remove(Group $group, mixed $inner): void
    {
        $id = GroupContentHandler::id($inner);
        $target = $id !== null ? GroupRemoteService::locate($group, $id) : null;

        if (! $target) {
            return;
        }

        $actorId = (int) ($group->actor_id ?? $target['post']->profile_id);

        $target['comment']
            ? GroupContentService::deleteComment($group, $target['comment'], $actorId)
            : GroupContentService::deletePost($group, $target['post'], $actorId);
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    protected static function like(Group $group, array $activity, bool $liked): void
    {
        $id = GroupContentHandler::id($activity['object'] ?? null);
        $target = $id !== null ? GroupRemoteService::locate($group, $id) : null;
        $voter = self::remoteProfile($activity['actor'] ?? null);

        if (! $target || ! $voter) {
            return;
        }

        $liked
            ? GroupContentHandler::storeLike($group, $target['post'], $target['comment'], $voter, GroupContentHandler::id($activity))
            : GroupContentHandler::removeLike($group, $target['post'], $target['comment'], $voter);
    }

    protected static function undo(Group $group, mixed $inner): void
    {
        if (! is_array($inner)) {
            return;
        }

        switch ($inner['type'] ?? null) {
            case 'Like':
                self::like($group, $inner, false);
                break;
            case 'Lock':
                self::lock($group, $inner['object'] ?? null, false);
                break;
            case 'Block':
                self::block($group, $inner, false);
                break;
        }
    }

    protected static function lock(Group $group, mixed $object, bool $locked): void
    {
        $id = GroupContentHandler::id($object);
        $target = $id !== null ? GroupRemoteService::locate($group, $id) : null;

        if (! $target || $target['comment'] !== null) {
            return;
        }

        $target['post']->comments_disabled = (int) $locked;
        $target['post']->saveQuietly();
        GroupApiService::forgetPost($group->id, $target['post']->id);
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    protected static function feature(Group $group, array $activity, bool $pinned): void
    {
        $collection = GroupContentHandler::id($activity['target'] ?? null);
        $metadata = is_array($group->metadata) ? $group->metadata : [];

        if ($collection === null || $collection !== ($metadata['featured'] ?? null)) {
            return;
        }

        $id = GroupContentHandler::id($activity['object'] ?? null);
        $target = $id !== null ? GroupRemoteService::locate($group, $id) : null;

        if (! $target || $target['comment'] !== null) {
            return;
        }

        $target['post']->pinned_at = $pinned ? Carbon::now() : null;
        $target['post']->saveQuietly();
        GroupApiService::forgetPost($group->id, $target['post']->id);
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    protected static function block(Group $group, array $activity, bool $blocked): void
    {
        if (GroupContentHandler::id($activity['target'] ?? null) !== $group->remote_url) {
            return;
        }

        $profile = self::localProfile($activity['object'] ?? null);

        if (! $profile) {
            return;
        }

        if (! $blocked) {
            GroupBlock::whereGroupId($group->id)->whereProfileId($profile->id)->whereIsUser(true)->delete();

            return;
        }

        if (! GroupBlock::whereGroupId($group->id)->whereProfileId($profile->id)->whereIsUser(true)->exists()) {
            $block = new GroupBlock;
            $block->group_id = $group->id;
            $block->admin_id = $group->actor_id;
            $block->profile_id = $profile->id;
            $block->name = $profile->username;
            $block->is_user = 1;
            $block->moderated = 0;
            $block->save();
        }

        GroupMember::query()->where('group_id', $group->id)->where('profile_id', $profile->id)->delete();
        GroupService::del($group->id);
        GroupService::delSelf($group->id, $profile->id);
    }

    protected static function localProfile(mixed $value): ?Profile
    {
        $url = GroupContentHandler::id($value);

        if ($url === null || ! Helpers::isLocalDomain((string) parse_url($url, PHP_URL_HOST))) {
            return null;
        }

        $profile = Helpers::profileFetch($url);

        return $profile && $profile->domain === null ? $profile : null;
    }

    protected static function remoteProfile(mixed $value): ?Profile
    {
        $url = GroupContentHandler::id($value);

        if ($url === null) {
            return null;
        }

        $profile = Helpers::profileFetch($url);

        return $profile && $profile->status === null ? $profile : null;
    }
}
