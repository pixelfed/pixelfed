<?php

namespace App\Federation\Handlers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Profile;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupNotificationService;
use App\Services\Groups\GroupPrivacyService;
use App\Services\GroupService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\QueryException;

class GroupInboxHandler
{
    const JOINS = ['Follow', 'Join'];

    const LEAVES = ['Leave'];

    public static function claims(array $payload): bool
    {
        return self::route($payload) !== null;
    }

    public static function handle(array $payload): bool
    {
        return self::process($payload);
    }

    public static function process(array $payload): bool
    {
        $remote = GroupRemoteHandler::route($payload);

        if ($remote && GroupRemoteHandler::handle($remote, $payload)) {
            return true;
        }

        $group = self::target($payload);

        if (! $group) {
            $moderation = GroupModerationHandler::route($payload);

            if ($moderation !== null) {
                return GroupModerationHandler::handle($moderation, $payload);
            }

            $route = GroupContentHandler::route($payload);

            return $route !== null && GroupContentHandler::handle($route, $payload);
        }

        $type = (string) ($payload['type'] ?? '');

        if (in_array($type, self::JOINS, true)) {
            self::join($group, $payload);
        } elseif (in_array($type, self::LEAVES, true) || $type === 'Undo') {
            self::leave($group, $payload);
        }

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected static function route(array $payload): ?array
    {
        if ($remote = GroupRemoteHandler::route($payload)) {
            return ['action' => 'remote', 'group' => $remote];
        }

        $group = self::target($payload);

        if ($group) {
            return ['action' => 'membership', 'group' => $group];
        }

        return GroupModerationHandler::route($payload) ?? GroupContentHandler::route($payload);
    }

    public static function target(array $payload): ?Group
    {
        $type = (string) ($payload['type'] ?? '');

        if (in_array($type, [...self::JOINS, ...self::LEAVES], true)) {
            return self::localGroup($payload['object'] ?? null);
        }

        if ($type !== 'Undo') {
            return null;
        }

        $inner = $payload['object'] ?? null;

        if (is_array($inner)) {
            if (! in_array($inner['type'] ?? null, self::JOINS, true)) {
                return null;
            }

            return self::localGroup($inner['object'] ?? null);
        }

        if (! is_string($inner) || $inner === '') {
            return null;
        }

        $member = GroupMember::whereActivityId($inner)->first();

        return $member ? Group::query()->find($member->group_id) : null;
    }

    public static function localGroup(mixed $id): ?Group
    {
        if (is_array($id)) {
            $id = $id['id'] ?? null;
        }

        if (! is_string($id) || $id === '') {
            return null;
        }

        $prefix = rtrim((string) config('app.url'), '/').'/groups/';

        if (! str_starts_with($id, $prefix)) {
            return null;
        }

        $rest = substr($id, strlen($prefix));

        if (! ctype_digit($rest)) {
            return null;
        }

        return Group::query()->where('local', true)->find($rest);
    }

    protected static function join(Group $group, array $payload): void
    {
        $actor = self::remoteActor($payload);

        if (! $actor || ! GroupFederationService::federates($group)) {
            return;
        }

        $follow = [
            'id' => (string) ($payload['id'] ?? ''),
            'type' => (string) $payload['type'],
            'actor' => (string) $actor->permalink(),
            'object' => (string) $group->permalink(),
        ];

        if (GroupFederationService::blocks($group, $actor)) {
            GroupFederationService::answerFollow($group, $actor, 'Reject', $follow);

            return;
        }

        $existing = GroupMember::whereGroupId($group->id)->whereProfileId($actor->id)->first();

        if ($existing) {
            if ($existing->rejected_at) {
                GroupFederationService::answerFollow($group, $actor, 'Reject', $follow);

                return;
            }

            if ($follow['id'] !== '' && $existing->activity_id !== $follow['id']) {
                $existing->activity_id = $follow['id'];
                $existing->save();
            }

            if (! $existing->join_request) {
                GroupFederationService::answerFollow($group, $actor, 'Accept', $follow);
            }

            return;
        }

        $pending = (bool) $group->is_private;

        if ($pending && ! GroupPrivacyService::keepsPrivate($actor->domain)) {
            GroupFederationService::answerFollow($group, $actor, 'Reject', $follow);
            GroupPrivacyService::decline($group, $actor);

            return;
        }

        if ((! $pending && GroupService::isFull($group)) || GroupService::getRejoinTimeout($group->id, $actor->id)) {
            GroupFederationService::answerFollow($group, $actor, 'Reject', $follow);

            return;
        }

        $member = new GroupMember;
        $member->group_id = $group->id;
        $member->profile_id = $actor->id;
        $member->role = 'member';
        $member->local_group = 1;
        $member->local_profile = 0;
        $member->join_request = (int) $pending;
        $member->approved_at = $pending ? null : now();
        $member->activity_id = $follow['id'] !== '' ? $follow['id'] : null;

        try {
            $member->save();
        } catch (QueryException) {
            return;
        }

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $actor->id);
        GroupService::log(
            (string) $group->id,
            (string) $actor->id,
            $pending ? 'group:join:request' : 'group:joined',
            null,
            GroupMember::class,
            (string) $member->id
        );

        if ($pending) {
            GroupNotificationService::notifyAdmins($group, (int) $actor->id, 'group:join:request');

            return;
        }

        GroupFederationService::answerFollow($group, $actor, 'Accept', $follow);
    }

    protected static function leave(Group $group, array $payload): void
    {
        $actor = self::remoteActor($payload);

        if (! $actor) {
            return;
        }

        $member = GroupMember::whereGroupId($group->id)->whereProfileId($actor->id)->first();

        if (! $member || $member->role === 'founder') {
            return;
        }

        $wasRequest = (bool) $member->join_request;
        $member->delete();

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $actor->id);
        GroupService::setRejoinTimeout($group->id, $actor->id);

        if ($wasRequest) {
            GroupNotificationService::forget('group:join:request', (int) $group->id, Group::class, (int) $actor->id);
        }

        GroupService::log((string) $group->id, (string) $actor->id, $wasRequest ? 'group:join:cancelled' : 'group:left');
    }

    protected static function remoteActor(array $payload): ?Profile
    {
        $url = $payload['actor'] ?? null;

        if (is_array($url)) {
            $url = $url['id'] ?? null;
        }

        if (! is_string($url) || $url === '') {
            return null;
        }

        $actor = Helpers::profileFetch($url);

        return $actor && $actor->domain !== null && $actor->status === null ? $actor : null;
    }
}
