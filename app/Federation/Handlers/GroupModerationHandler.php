<?php

namespace App\Federation\Handlers;

use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\Profile;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupModerationService;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use App\Util\ActivityPub\Helpers;

class GroupModerationHandler
{
    const REPORT_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{action: string, group: Group, post?: GroupPost|null, comment?: GroupComment|null, targets?: list<array{post: GroupPost, comment: GroupComment|null}>, collection?: string}|null
     */
    public static function route(array $payload): ?array
    {
        if (! GroupFederationService::enabled()) {
            return null;
        }

        $type = (string) ($payload['type'] ?? '');
        $object = $payload['object'] ?? null;

        if ($type === 'Undo' && is_array($object)) {
            $inner = self::route($object);

            return $inner && in_array($inner['action'], ['lock', 'block'], true)
                ? [...$inner, 'action' => 'un'.$inner['action']]
                : null;
        }

        return match ($type) {
            'Lock' => self::routeLock($object),
            'Add', 'Remove' => self::routeCollection($type, $payload),
            'Block' => self::routeBlock($payload),
            'Flag' => self::routeFlag($payload),
            default => null,
        };
    }

    /**
     * @param  array{action: string, group: Group, post?: GroupPost|null, comment?: GroupComment|null, targets?: list<array{post: GroupPost, comment: GroupComment|null}>, collection?: string}  $route
     * @param  array<string, mixed>  $payload
     */
    public static function handle(array $route, array $payload): bool
    {
        $actor = self::actor($payload);
        $group = $route['group'];

        if (! $actor) {
            return true;
        }

        if ($route['action'] === 'report') {
            self::report($group, $actor, $route['targets'] ?? [], $payload);

            return true;
        }

        if (($route['collection'] ?? null) === 'moderators' || ! GroupFederationService::moderates($group, $actor)) {
            return true;
        }

        $post = $route['post'] ?? null;
        $done = match ($route['action']) {
            'lock', 'unlock' => $post && GroupModerationService::lock($group, $post, $actor->id, $route['action'] === 'lock'),
            'pin' => $post && ! $post->pinned_at && GroupModerationService::pin($group, $post, $actor->id),
            'unpin' => $post && GroupModerationService::unpin($group, $post, $actor->id),
            'block' => self::block($group, $actor, $payload),
            'unblock' => self::unblock($group, $actor, $payload),
            default => false,
        };

        if ($done) {
            GroupFederationService::relay($group, $payload, $actor);
        }

        return true;
    }

    protected static function routeLock(mixed $object): ?array
    {
        $id = GroupContentHandler::id($object);
        $target = $id !== null ? GroupContentHandler::find($id) : null;

        return $target && $target['comment'] === null ? ['action' => 'lock', 'group' => $target['group'], 'post' => $target['post']] : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function routeCollection(string $type, array $payload): ?array
    {
        $collection = self::collection(GroupContentHandler::id($payload['target'] ?? null));

        if (! $collection) {
            return null;
        }

        [$group, $name] = $collection;

        if ($name === 'moderators') {
            return ['action' => 'ignore', 'group' => $group, 'collection' => 'moderators'];
        }

        $id = GroupContentHandler::id($payload['object'] ?? null);
        $target = $id !== null ? GroupContentHandler::find($id) : null;

        if (! $target || $target['comment'] !== null || (int) $target['group']->id !== (int) $group->id) {
            return ['action' => 'ignore', 'group' => $group, 'collection' => 'featured'];
        }

        return ['action' => $type === 'Add' ? 'pin' : 'unpin', 'group' => $group, 'post' => $target['post'], 'collection' => 'featured'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function routeBlock(array $payload): ?array
    {
        $group = GroupInboxHandler::localGroup($payload['target'] ?? null);

        return $group ? ['action' => 'block', 'group' => $group] : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function routeFlag(array $payload): ?array
    {
        $objects = $payload['object'] ?? null;
        $objects = is_array($objects) && array_is_list($objects) ? $objects : [$objects];
        $targets = [];
        $group = null;

        foreach ($objects as $object) {
            $id = GroupContentHandler::id($object);
            $target = $id !== null ? GroupContentHandler::find($id) : null;

            if (! $target || ($group && (int) $group->id !== (int) $target['group']->id)) {
                continue;
            }

            $group = $target['group'];
            $targets[] = ['post' => $target['post'], 'comment' => $target['comment']];
        }

        return $group ? ['action' => 'report', 'group' => $group, 'targets' => $targets] : null;
    }

    /**
     * @return array{0: Group, 1: string}|null
     */
    public static function collection(?string $id): ?array
    {
        $prefix = rtrim((string) config('app.url'), '/').'/groups/';

        if ($id === null || ! str_starts_with($id, $prefix) || ! preg_match('~^(\d+)/(featured|moderators)$~', substr($id, strlen($prefix)), $match)) {
            return null;
        }

        $group = Group::query()->where('local', true)->find($match[1]);

        return $group ? [$group, $match[2]] : null;
    }

    protected static function block(Group $group, Profile $actor, array $payload): bool
    {
        $target = self::profile($payload['object'] ?? null);

        if (! $target || ! GroupModerationService::outranks($group, $actor->id, $target->id)) {
            return false;
        }

        if (GroupBlock::whereGroupId($group->id)->whereProfileId($target->id)->whereIsUser(true)->exists()) {
            return false;
        }

        $reason = is_string($payload['summary'] ?? null) ? $payload['summary'] : null;
        [, $member] = GroupModerationService::block($group, $target, $actor->id, $reason, (bool) ($payload['removeData'] ?? false));

        if ($member && ! $member->local_profile) {
            GroupFederationService::memberRemoved($member);
        }

        return true;
    }

    protected static function unblock(Group $group, Profile $actor, array $payload): bool
    {
        $inner = is_array($payload['object'] ?? null) ? $payload['object'] : [];
        $target = self::profile($inner['object'] ?? null);

        if (! $target) {
            return false;
        }

        $block = GroupBlock::whereGroupId($group->id)->whereProfileId($target->id)->whereIsUser(true)->first();

        if (! $block) {
            return false;
        }

        GroupModerationService::unblock($group, $block, $actor->id);

        return true;
    }

    /**
     * @param  list<array{post: GroupPost, comment: GroupComment|null}>  $targets
     * @param  array<string, mixed>  $payload
     */
    protected static function report(Group $group, Profile $actor, array $targets, array $payload): void
    {
        if ($actor->domain === null || GroupFederationService::blocks($group, $actor) || ! GroupFederationService::federates($group)) {
            return;
        }

        $summary = is_string($payload['summary'] ?? null) ? trim(strip_tags($payload['summary'])) : (is_string($payload['content'] ?? null) ? trim(strip_tags($payload['content'])) : '');
        $type = preg_match('/\bspam\b/i', $summary) ? 'spam' : 'other';

        foreach ($targets as $target) {
            $item = $target['comment'] ?? $target['post'];
            $itemType = $item instanceof GroupComment ? GroupComment::class : GroupPost::class;

            if ((int) $item->profile_id === (int) $actor->id) {
                continue;
            }

            $exists = GroupReport::whereGroupId($group->id)
                ->whereProfileId($actor->id)
                ->whereItemType($itemType)
                ->whereItemId((string) $item->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $report = new GroupReport;
            $report->group_id = $group->id;
            $report->profile_id = $actor->id;
            $report->type = $type;
            $report->item_type = $itemType;
            $report->item_id = (string) $item->id;
            $report->open = 1;
            $report->metadata = (string) json_encode(array_filter([
                'comment' => $summary !== '' ? mb_substr($summary, 0, self::REPORT_LENGTH) : null,
                'domain' => $actor->domain,
                'activity_id' => is_string($payload['id'] ?? null) ? $payload['id'] : null,
            ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $report->save();

            GroupNotificationService::reported($group, (int) $actor->id);

            GroupService::log(
                (string) $group->id,
                (string) $actor->id,
                'group:report:create',
                ['type' => $type, 'report_id' => $report->id, 'profile_id' => (string) $item->profile_id],
                GroupReport::class,
                (string) $report->id
            );
        }
    }

    protected static function profile(mixed $value): ?Profile
    {
        $url = GroupContentHandler::id($value);

        if ($url === null) {
            return null;
        }

        $profile = Helpers::profileFetch($url);

        return $profile && $profile->status === null ? $profile : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function actor(array $payload): ?Profile
    {
        $actor = self::profile($payload['actor'] ?? null);

        return $actor && $actor->domain !== null ? $actor : null;
    }
}
