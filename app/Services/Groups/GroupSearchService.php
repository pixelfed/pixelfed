<?php

namespace App\Services\Groups;

use App\Federation\Handlers\GroupContentHandler;
use App\Federation\Handlers\GroupInboxHandler;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Services\ActorTypeService;
use App\Services\GroupService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;

class GroupSearchService
{
    const MAX_HOPS = 8;

    const CHANNEL_RECHECK_KEY = 'pf:groups:channel-recheck:';

    const CHANNEL_RECHECK_TTL = 86400;

    const HANDLE = '/^!([a-z0-9_.-]{1,64})@([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,63})$/i';

    /**
     * @return array<int, int>
     */
    public static function named(string $query, ?int $pid, int $limit = 12): array
    {
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], ltrim(trim($query), '!@')).'%';
        $mine = $pid ? GroupMember::query()->where('profile_id', $pid)->where('join_request', false)->pluck('group_id')->all() : [];

        return Group::query()->whereNull('status')
            ->where(fn ($query) => $query->where('name', 'like', $term)->orWhere('slug', 'like', $term)->orWhere('acct', 'like', $term))
            ->where(fn ($query) => $query->where(fn ($local) => $local->where('local', true)->where('discoverable', true))->orWhereIn('id', $mine))
            ->withCount(['members as joined_count' => fn ($query) => $query->where('join_request', false)])
            ->orderByDesc('joined_count')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function isLink(string $query): bool
    {
        return (bool) preg_match('~^https://\S+$~i', trim($query));
    }

    public static function isGroupHandle(string $query): bool
    {
        return (bool) preg_match(self::HANDLE, trim($query));
    }

    /**
     * @return array{group: Group, post: GroupPost|null}|null
     */
    public static function open(string $query, int $pid, bool $resolve): ?array
    {
        $query = trim($query);

        if (! GroupService::enabled()) {
            return null;
        }

        $found = self::isLink($query) ? self::link($query, $resolve) : self::handle($query, $resolve);

        if (! $found || GroupService::isBlocked($found['group']->id, $pid)) {
            return null;
        }

        if ($found['post'] && $found['group']->is_private && ! GroupService::isMember($found['group']->id, $pid)) {
            $found['post'] = null;
        }

        return $found;
    }

    /**
     * @return array{group: Group, post: GroupPost|null}|null
     */
    protected static function handle(string $query, bool $resolve): ?array
    {
        if (! preg_match(GroupRemoteService::HANDLE, $query, $match)) {
            return null;
        }

        if (! Helpers::isLocalDomain(strtolower($match[2])) && ! ($resolve && GroupFederationService::remote())) {
            $known = Group::query()->where('local', false)->whereNull('status')->where('acct', strtolower($match[1].'@'.$match[2]))->first();

            return $known ? ['group' => $known, 'post' => null] : null;
        }

        $group = GroupRemoteService::resolve($query);

        return $group && $group->status === null ? ['group' => $group, 'post' => null] : null;
    }

    /**
     * @return array{group: Group, post: GroupPost|null}|null
     */
    protected static function link(string $url, bool $resolve): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        if (Helpers::isLocalDomain($host)) {
            return self::local($url);
        }

        $known = self::known($url);

        if ($known || ! $resolve || ! GroupFederationService::remote() || ! Helpers::validateUrl($url)) {
            return $known;
        }

        $object = GroupRemoteService::fetch($url);

        if (! $object) {
            return null;
        }

        if (in_array('Group', (array) ($object['type'] ?? []), true)) {
            $group = GroupRemoteService::upsert($object);

            return $group && $group->status === null ? ['group' => $group, 'post' => null] : null;
        }

        return self::remotePost($object);
    }

    /**
     * @return array{group: Group, post: GroupPost|null}|null
     */
    protected static function local(string $url): ?array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (! preg_match('~^/groups/(\d+)(?:/(p|c)/(\d+))?/?$~', $path, $match)) {
            $group = GroupInboxHandler::localGroup(rtrim($url, '/'));

            return $group && $group->status === null ? ['group' => $group, 'post' => null] : null;
        }

        $group = Group::query()->whereNull('status')->find($match[1]);

        if (! $group) {
            return null;
        }

        if (! isset($match[2])) {
            return ['group' => $group, 'post' => null];
        }

        $post = $match[2] === 'p'
            ? GroupPost::query()->where('group_id', $group->id)->find($match[3])
            : self::postOf(GroupComment::query()->where('group_id', $group->id)->find($match[3]));

        return ['group' => $group, 'post' => $post];
    }

    /**
     * @return array{group: Group, post: GroupPost|null}|null
     */
    protected static function known(string $url): ?array
    {
        $group = Group::query()->where('local', false)->whereNull('status')
            ->where(fn ($query) => $query->where('remote_url', $url)->orWhere('remote_url', rtrim($url, '/')))
            ->first();

        if ($group) {
            return ['group' => $group, 'post' => null];
        }

        $post = GroupPost::query()->where('remote_url', $url)->first()
            ?? self::postOf(GroupComment::query()->where('remote_url', $url)->first());
        $group = $post ? Group::query()->whereNull('status')->find($post->group_id) : null;

        return $group ? ['group' => $group, 'post' => $post] : null;
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array{group: Group, post: GroupPost|null}|null
     */
    protected static function remotePost(array $object): ?array
    {
        if (! in_array($object['type'] ?? null, GroupContentHandler::OBJECT_TYPES, true)) {
            return null;
        }

        $audience = self::audience($object);
        $group = $audience ? GroupRemoteService::fromUrl($audience) : null;

        if (! $group || $group->local || $group->status !== null) {
            return null;
        }

        if ($group->is_private) {
            return ['group' => $group, 'post' => null];
        }

        $hops = 0;

        while (($parent = GroupContentHandler::id($object['inReplyTo'] ?? null)) !== null) {
            $stored = GroupRemoteService::locate($group, $parent);

            if ($stored) {
                return ['group' => $group, 'post' => $stored['post']];
            }

            $next = $hops < self::MAX_HOPS && Helpers::validateUrl($parent) ? GroupRemoteService::fetch($parent) : null;

            if (! $next || GroupContentHandler::id($next) !== $parent || ! in_array($next['type'] ?? null, GroupContentHandler::OBJECT_TYPES, true)) {
                return ['group' => $group, 'post' => null];
            }

            $object = $next;
            $hops++;
        }

        $id = (string) GroupContentHandler::id($object);
        $stored = GroupRemoteService::locate($group, $id);

        if (! $stored) {
            GroupRemoteService::ingest($group, $object);
            $stored = GroupRemoteService::locate($group, $id);
        }

        return ['group' => $group, 'post' => $stored['post'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    protected static function audience(array $object): ?string
    {
        $audience = GroupContentHandler::id($object['audience'] ?? null);

        if ($audience !== null && str_starts_with(strtolower($audience), 'https://')) {
            return $audience;
        }

        $host = strtolower((string) parse_url((string) GroupContentHandler::id($object), PHP_URL_HOST));

        foreach (['to', 'cc'] as $field) {
            foreach ((array) ($object[$field] ?? []) as $target) {
                $target = GroupContentHandler::id($target);

                if ($target === null || ! str_starts_with(strtolower($target), 'https://')) {
                    continue;
                }

                $group = Group::query()->where('local', false)->whereNull('status')->where('remote_url', $target)->first();

                if ($group && strtolower((string) $group->domain) === $host) {
                    return $target;
                }
            }
        }

        return null;
    }

    public static function ofActor(Profile $profile, bool $resolve = false): ?Group
    {
        if ($profile->domain === null || ! GroupService::enabled()) {
            return null;
        }

        if ($resolve) {
            $profile = ActorTypeService::ensure($profile);
        }

        $group = Group::query()->where('local', false)->whereNull('status')
            ->where(fn ($query) => $query->where('actor_id', $profile->id)->orWhere('remote_url', $profile->remote_url))
            ->first();

        if ($group || ! $resolve || $profile->actor_type !== 'Group' || ! GroupFederationService::remote() || ! is_string($profile->remote_url)) {
            return $group;
        }

        if (RemoteVideoChannelService::isChannel($profile->id) && ! Cache::add(self::CHANNEL_RECHECK_KEY.$profile->id, 1, self::CHANNEL_RECHECK_TTL)) {
            return null;
        }

        return GroupRemoteService::fromUrl($profile->remote_url);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    public static function actorGroups(array $ids): array
    {
        if ($ids === [] || ! GroupService::enabled()) {
            return [];
        }

        $byActor = Group::query()->where('local', false)->whereNull('status')->whereIn('actor_id', $ids)->pluck('id', 'actor_id')->all();
        $typed = Profile::query()->whereIn('id', $ids)->where('actor_type', 'Group')->whereNotNull('remote_url')->pluck('remote_url', 'id')->all();
        $typed = array_diff_key($typed, array_flip(RemoteVideoChannelService::channelIds(array_keys($typed))));
        $out = [];

        foreach ($byActor as $actor => $gid) {
            $out[(int) $actor] = (int) $gid;
        }

        foreach ($typed as $id => $url) {
            if (isset($out[(int) $id])) {
                continue;
            }

            $gid = Group::query()->where('local', false)->whereNull('status')->where('remote_url', $url)->value('id');
            $out[(int) $id] = $gid ? (int) $gid : 0;
        }

        return $out;
    }

    protected static function postOf(?GroupComment $comment): ?GroupPost
    {
        return $comment ? GroupPost::query()->where('group_id', $comment->group_id)->find($comment->status_id) : null;
    }
}
