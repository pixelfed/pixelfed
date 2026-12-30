<?php

namespace App\Services\Groups;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Federation\Handlers\GroupContentHandler;
use App\Federation\Handlers\GroupInboxHandler;
use App\Jobs\Federation\DeliverMemberActivity;
use App\Jobs\GroupsPipeline\RemoteGroupSyncPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Profile;
use App\Models\User;
use App\Services\ActivityPubFanoutService;
use App\Services\ActivityPubFetchService;
use App\Services\Federation\FederationPolicy;
use App\Services\FetchCacheService;
use App\Services\GroupService;
use App\Services\InstanceService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;

class GroupRemoteService
{
    const HANDLE = '/^[!@]?([a-z0-9_.-]{1,64})@([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,63})$/i';

    const STALE_HOURS = 24;

    const BACKFILL = 20;

    const NAME_LENGTH = 100;

    const DESCRIPTION_LENGTH = 5000;

    const STAFF_LIMIT = 25;

    public static function isRemote(?Group $group): bool
    {
        return $group !== null && ! $group->local && is_string($group->remote_url) && $group->remote_url !== '' && $group->status === null;
    }

    public static function looksRemote(string $query): bool
    {
        $query = trim($query);

        if (preg_match(self::HANDLE, $query, $match)) {
            return ! Helpers::isLocalDomain(strtolower($match[2]));
        }

        return str_starts_with(strtolower($query), 'https://') && ! Helpers::isLocalDomain((string) parse_url($query, PHP_URL_HOST));
    }

    public static function resolve(string $query): ?Group
    {
        $query = trim($query);

        if (preg_match(self::HANDLE, $query, $match)) {
            $name = strtolower($match[1]);
            $host = strtolower($match[2]);

            if (Helpers::isLocalDomain($host)) {
                return Group::query()->where('local', true)->whereNull('status')->where('slug', $name)->first();
            }

            $existing = Group::query()->where('local', false)->where('acct', $name.'@'.$host)->first();

            if ($existing) {
                self::refreshIfStale($existing);

                return $existing->status === null ? $existing : null;
            }

            foreach (self::webfinger($name, $host) as $href) {
                if ($group = self::fromUrl($href)) {
                    return $group;
                }
            }

            return null;
        }

        if (! str_starts_with(strtolower($query), 'https://')) {
            return null;
        }

        if (Helpers::isLocalDomain((string) parse_url($query, PHP_URL_HOST))) {
            return GroupInboxHandler::localGroup(rtrim($query, '/'));
        }

        return self::fromUrl($query);
    }

    public static function fromUrl(string $url): ?Group
    {
        $existing = Group::query()->where('local', false)->where('remote_url', $url)->first();

        if ($existing) {
            self::refreshIfStale($existing);

            return $existing->status === null ? $existing : null;
        }

        $actor = self::fetch($url);

        return $actor ? self::upsert($actor) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fetch(string $url): ?array
    {
        if (! Helpers::validateUrl($url)) {
            return null;
        }

        $body = ActivityPubFetchService::get($url);
        $json = is_string($body) ? json_decode($body, true) : null;

        return is_array($json) ? $json : null;
    }

    /**
     * @return list<string>
     */
    public static function webfinger(string $name, string $host): array
    {
        $json = FetchCacheService::getJson('https://'.$host.'/.well-known/webfinger?resource=acct:'.$name.'@'.$host);

        if (! is_array($json) || ! is_array($json['links'] ?? null)) {
            return [];
        }

        return collect($json['links'])
            ->filter(fn ($link) => is_array($link)
                && ($link['rel'] ?? null) === 'self'
                && is_string($link['href'] ?? null)
                && str_starts_with((string) ($link['type'] ?? ''), 'application/'))
            ->sortByDesc(fn (array $link) => ($link['properties']['https://www.w3.org/ns/activitystreams#type'] ?? null) === 'Group')
            ->pluck('href')
            ->unique()
            ->take(3)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $actor
     */
    public static function upsert(array $actor): ?Group
    {
        $types = (array) ($actor['type'] ?? []);
        $id = GroupContentHandler::id($actor);
        $inbox = is_string($actor['inbox'] ?? null) ? $actor['inbox'] : null;
        $username = is_string($actor['preferredUsername'] ?? null) ? strtolower(trim($actor['preferredUsername'])) : '';

        if (! in_array('Group', $types, true) || $id === null || $inbox === null || $username === '' || ! str_starts_with(strtolower($id), 'https://')) {
            return null;
        }

        if (RemoteVideoChannelService::looksLikeChannel($actor)) {
            return null;
        }

        $host = strtolower((string) parse_url($id, PHP_URL_HOST));

        if (
            $host === ''
            || Helpers::isLocalDomain($host)
            || strtolower((string) parse_url($inbox, PHP_URL_HOST)) !== $host
            || ! FederationPolicy::allows($host)
            || ! Helpers::validateUrl($id)
        ) {
            return null;
        }

        $profile = Helpers::profileFetch($id);

        if ($profile) {
            RemoteVideoChannelService::sync($profile, $actor);
        }

        $group = Group::query()->where('remote_url', $id)->first() ?? new Group;
        $created = ! $group->exists;
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $url = fn (mixed $value) => is_string($value) && str_starts_with(strtolower($value), 'https://') ? $value : null;
        $image = fn (mixed $value) => $url(is_array($value) ? ($value['url'] ?? null) : $value);
        $endpoints = is_array($actor['endpoints'] ?? null) ? $actor['endpoints'] : [];
        $name = trim(strip_tags((string) ($actor['name'] ?? '')));
        $summary = is_string($actor['summary'] ?? null) ? GroupContentHandler::text($actor['summary']) : '';

        $changed = [];

        foreach ([
            'avatar' => $image($actor['icon'] ?? null),
            'header' => $image($actor['image'] ?? null),
        ] as $kind => $value) {
            if (($metadata[$kind]['url'] ?? null) !== $value) {
                $changed[] = $kind;
            }

            if ($value) {
                $metadata[$kind] = ($metadata[$kind]['url'] ?? null) === $value ? $metadata[$kind] : ['url' => $value];
            } else {
                unset($metadata[$kind]);
            }
        }

        $metadata['url'] = $url(is_array($actor['url'] ?? null) ? ($actor['url']['href'] ?? null) : ($actor['url'] ?? null)) ?? $id;
        $metadata['outbox'] = $url($actor['outbox'] ?? null);
        $metadata['followers'] = $url($actor['followers'] ?? null);
        $metadata['featured'] = $url($actor['featured'] ?? null);
        $metadata['moderators'] = $url($actor['moderators'] ?? null) ?? $url($actor['attributedTo'] ?? null);
        $metadata['moderator_urls'] = is_array($actor['attributedTo'] ?? null) && array_is_list($actor['attributedTo'])
            ? array_values(array_filter(array_slice(array_map(fn ($item) => $url(GroupContentHandler::id($item)), $actor['attributedTo']), 0, self::STAFF_LIMIT)))
            : null;
        $metadata['shared_inbox'] = $url($endpoints['sharedInbox'] ?? null);
        $metadata['posting_restricted'] = (bool) ($actor['postingRestrictedToMods'] ?? false);
        $metadata['wall'] = $url($actor['wall'] ?? $actor['sm:wall'] ?? null);
        $access = $actor['accessType'] ?? $actor['sm:accessType'] ?? null;
        $metadata['style'] = GroupDialectService::detect(is_string($metadata['software'] ?? null) ? $metadata['software'] : null, array_filter($metadata));

        $group->local = 0;
        $group->remote_url = $id;
        $group->inbox_url = $inbox;
        $group->acct = $username.'@'.$host;
        $group->domain = $host;
        $group->actor_id = $profile?->id;
        $group->name = mb_substr($name !== '' ? $name : $username, 0, self::NAME_LENGTH);
        $group->description = $summary !== '' ? e(mb_substr($summary, 0, self::DESCRIPTION_LENGTH)) : null;
        $group->is_private = (int) (($actor['manuallyApprovesFollowers'] ?? false) === true || in_array($access, ['closed', 'private'], true));
        $group->local_only = 0;
        $group->activitypub = 1;
        $group->discoverable = (int) (($actor['discoverable'] ?? true) !== false);
        $group->is_nsfw = (int) (bool) ($actor['sensitive'] ?? false);
        $group->metadata = array_filter($metadata, fn ($value) => $value !== null);
        $group->remote_fetched_at = Carbon::now();

        if ($created) {
            $group->profile_id = null;
            $group->last_active_at = Carbon::now();
        }

        $group->save();
        GroupApiService::del($group->id);

        if (! $created) {
            foreach ($changed as $kind) {
                GroupImageCopyService::dropKind((int) $group->id, $kind);
            }

            if ($changed !== []) {
                GroupImageCopyService::queueGroup($group);
            }
        }

        if ($created) {
            RemoteGroupSyncPipeline::dispatch((int) $group->id, true)->onQueue('groups');
        }

        return $group;
    }

    public static function refreshIfStale(Group $group): void
    {
        if (! self::isRemote($group) || ! GroupFederationService::remote()) {
            return;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $stale = ! $group->remote_fetched_at || $group->remote_fetched_at->lt(Carbon::now()->subHours(self::STALE_HOURS));
        $backfill = ! isset($metadata['backfilled_at']) && (! $group->is_private || self::hasLocalMembers($group));

        if ($stale || $backfill) {
            RemoteGroupSyncPipeline::dispatch((int) $group->id, $backfill)->onQueue('groups');
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return list<string>|null
     */
    protected static function staff(array $metadata): ?array
    {
        if (is_string($metadata['moderators'] ?? null)) {
            $collection = self::fetch($metadata['moderators']);

            if ($collection === null) {
                return null;
            }

            if (in_array($collection['type'] ?? null, ['Person', 'Service', 'Application'], true)) {
                $urls = [GroupContentHandler::id($collection)];
            } else {
                $items = $collection['orderedItems'] ?? $collection['items'] ?? null;

                if (! is_array($items)) {
                    $first = $collection['first'] ?? null;
                    $page = is_string($first) ? self::fetch($first) : (is_array($first) ? $first : null);
                    $items = $page['orderedItems'] ?? $page['items'] ?? [];
                }

                $urls = array_map(fn ($item) => GroupContentHandler::id($item), is_array($items) ? $items : []);
            }
        } elseif (is_array($metadata['moderator_urls'] ?? null)) {
            $urls = $metadata['moderator_urls'];
        } else {
            return null;
        }

        $urls = array_slice(array_values(array_unique(array_filter($urls, fn ($url) => is_string($url) && str_starts_with(strtolower($url), 'https://')))), 0, self::STAFF_LIMIT);
        $ids = [];

        foreach ($urls as $url) {
            $profile = Helpers::profileFetch($url);

            if ($profile instanceof Profile && $profile->status === null) {
                $ids[] = (string) $profile->id;
            }
        }

        return $ids;
    }

    public static function hasLocalMembers(Group $group, bool $includeRequests = false): bool
    {
        return GroupMember::query()
            ->where('group_id', $group->id)
            ->where('local_profile', true)
            ->when(! $includeRequests, fn ($query) => $query->where('join_request', false))
            ->exists();
    }

    public static function sync(Group $group, bool $backfill): void
    {
        if (! self::isRemote($group) || ! GroupFederationService::remote()) {
            return;
        }

        if (! $group->remote_fetched_at || $group->remote_fetched_at->lt(Carbon::now()->subMinutes(5))) {
            $actor = self::fetch((string) $group->remote_url);

            if ($actor && GroupContentHandler::id($actor) === $group->remote_url) {
                $group = self::upsert($actor) ?? $group;
            }
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        if (isset($metadata['followers'])) {
            $followers = self::fetch($metadata['followers']);

            if (is_numeric($followers['totalItems'] ?? null)) {
                $metadata['member_count'] = (int) $followers['totalItems'];
            }
        }

        $software = InstanceService::software((string) $group->domain) ?: (GroupPrivacyService::software((string) $group->domain)['name'] ?? null);

        if (is_string($software) && $software !== '') {
            $metadata['software'] = strtolower($software);
        }

        $metadata['style'] = GroupDialectService::detect($metadata['software'] ?? null, $metadata);

        $staff = self::staff($metadata);

        if ($staff !== null) {
            $metadata['moderator_ids'] = $staff;
        }

        if ($backfill && ! isset($metadata['backfilled_at']) && (! $group->is_private || self::hasLocalMembers($group))) {
            self::backfill($group);
            $metadata['backfilled_at'] = Carbon::now()->toAtomString();
        }

        $group->metadata = GroupImageCopyService::keepCopies((int) $group->id, $metadata);
        $group->saveQuietly();
        GroupApiService::del($group->id);
        GroupImageCopyService::queueGroup($group);
    }

    public static function backfill(Group $group): int
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $source = GroupDialectService::style($group) === GroupDialectService::WALL && is_string($metadata['wall'] ?? null)
            ? $metadata['wall']
            : ($metadata['outbox'] ?? null);
        $outbox = is_string($source) ? self::fetch($source) : null;

        if (! $outbox) {
            return 0;
        }

        $items = $outbox['orderedItems'] ?? $outbox['items'] ?? null;

        if (! is_array($items) && isset($outbox['first'])) {
            $first = is_string($outbox['first']) ? self::fetch($outbox['first']) : (is_array($outbox['first']) ? $outbox['first'] : null);
            $items = $first['orderedItems'] ?? $first['items'] ?? null;
        }

        if (! is_array($items)) {
            return 0;
        }

        $stored = 0;

        foreach (array_slice(array_values($items), 0, self::BACKFILL) as $item) {
            $object = self::unwrap($item);

            if ($object && ! isset($object['inReplyTo']) && self::ingest($group, $object) instanceof GroupPost) {
                $stored++;
            }
        }

        return $stored;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function unwrap(mixed $item): ?array
    {
        for ($depth = 0; $depth < 3; $depth++) {
            if (is_string($item)) {
                $item = self::fetch($item);
            }

            if (! is_array($item)) {
                return null;
            }

            $type = $item['type'] ?? null;

            if (in_array($type, GroupContentHandler::OBJECT_TYPES, true)) {
                return $item;
            }

            if (! in_array($type, ['Announce', 'Create'], true)) {
                return null;
            }

            $item = $item['object'] ?? null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function ingest(Group $group, array $object): GroupPost|GroupComment|null
    {
        $object = self::verified($group, $object);

        if (! $object) {
            return null;
        }

        $id = (string) GroupContentHandler::id($object);

        if (self::locate($group, $id)) {
            return null;
        }

        $author = self::author($object);

        if (! $author) {
            return null;
        }

        $reply = GroupContentHandler::id($object['inReplyTo'] ?? null);

        if ($reply === null) {
            return GroupContentHandler::storePost($group, $author, $object, 'remote');
        }

        $target = self::locate($group, $reply);

        if (! $target) {
            return null;
        }

        return GroupContentHandler::storeComment($group, $target['post'], $target['comment'], $author, $object);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>|null
     */
    public static function verified(Group $group, array $object): ?array
    {
        $id = GroupContentHandler::id($object);

        if ($id === null || ! in_array($object['type'] ?? null, GroupContentHandler::OBJECT_TYPES, true)) {
            return null;
        }

        $host = strtolower((string) parse_url($id, PHP_URL_HOST));

        if ($host === '' || Helpers::isLocalDomain($host)) {
            return null;
        }

        if ($host === strtolower((string) $group->domain) && isset($object['attributedTo'])) {
            return $object;
        }

        $fetched = self::fetch($id);

        if ($fetched && GroupContentHandler::id($fetched) === $id && in_array($fetched['type'] ?? null, GroupContentHandler::OBJECT_TYPES, true)) {
            return $fetched;
        }

        return $group->is_private && isset($object['attributedTo']) ? $object : null;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function author(array $object): ?Profile
    {
        $author = $object['attributedTo'] ?? null;

        if (is_array($author) && array_is_list($author)) {
            $author = $author[0] ?? null;
        }

        $url = GroupContentHandler::id($author);

        if ($url === null || strtolower((string) parse_url($url, PHP_URL_HOST)) !== strtolower((string) parse_url((string) GroupContentHandler::id($object), PHP_URL_HOST))) {
            return null;
        }

        $profile = Helpers::profileFetch($url);

        return $profile && $profile->domain !== null && $profile->status === null ? $profile : null;
    }

    /**
     * @return array{post: GroupPost, comment: GroupComment|null}|null
     */
    public static function locate(Group $group, string $id): ?array
    {
        $prefix = GroupActivityBuilder::localUrl($group, '/');

        if (str_starts_with($id, $prefix) && preg_match('~^(p|c)/(\d+)$~', substr($id, strlen($prefix)), $match)) {
            if ($match[1] === 'p') {
                $post = GroupPost::query()->where('group_id', $group->id)->find($match[2]);

                return $post ? ['post' => $post, 'comment' => null] : null;
            }

            $comment = GroupComment::query()->where('group_id', $group->id)->find($match[2]);
            $post = $comment ? GroupPost::query()->where('group_id', $group->id)->find($comment->status_id) : null;

            return $post ? ['post' => $post, 'comment' => $comment] : null;
        }

        $post = GroupPost::query()->where('group_id', $group->id)->where('remote_url', $id)->first();

        if ($post) {
            return ['post' => $post, 'comment' => null];
        }

        $comment = GroupComment::query()->where('group_id', $group->id)->where('remote_url', $id)->first();
        $post = $comment ? GroupPost::query()->where('group_id', $group->id)->find($comment->status_id) : null;

        return $post ? ['post' => $post, 'comment' => $comment] : null;
    }

    public static function join(Group $group, User $user): GroupMember
    {
        $existing = GroupMember::query()->where('group_id', $group->id)->where('profile_id', $user->profile_id)->first();

        if ($existing) {
            return $existing;
        }

        $member = new GroupMember;
        $member->group_id = $group->id;
        $member->profile_id = (int) $user->profile_id;
        $member->role = 'member';
        $member->local_group = 0;
        $member->local_profile = 1;
        $member->join_request = 1;
        $member->save();

        $member->activity_id = GroupActivityBuilder::localUrl($group, '/follows/'.$member->id);
        $member->save();

        $profile = Profile::query()->find($user->profile_id);

        if ($profile) {
            self::send($group, $profile, self::follow($group, $member, $profile));
        }

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $user->profile_id);
        GroupService::log((string) $group->id, (string) $user->profile_id, 'group:join:request', null, GroupMember::class, (string) $member->id);

        return $member;
    }

    public static function leave(Group $group, GroupMember $member): void
    {
        $profile = Profile::query()->find($member->profile_id);

        if ($profile && $profile->domain === null) {
            $follow = self::follow($group, $member, $profile);
            unset($follow['@context']);

            self::send($group, $profile, [
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $follow['id'].'#undo',
                'type' => 'Undo',
                'actor' => $follow['actor'],
                'object' => $follow,
            ]);
        }

        $member->delete();

        GroupService::del($group->id);
        GroupService::delSelf($group->id, $member->profile_id);
    }

    public static function forceSync(Group $group): void
    {
        $group->remote_fetched_at = null;
        $group->saveQuietly();

        RemoteGroupSyncPipeline::dispatch((int) $group->id, false)->onQueue('groups');
    }

    public static function leaveAll(Group $group, int $limit = 200): int
    {
        $members = GroupMember::query()->where('group_id', $group->id)->orderBy('id')->limit($limit)->get();

        foreach ($members as $member) {
            $profile = Profile::query()->find($member->profile_id);

            if ($profile && $profile->domain === null && GroupFederationService::remote() && is_string($group->inbox_url) && $group->inbox_url !== '') {
                $follow = self::follow($group, $member, $profile);
                unset($follow['@context']);

                DeliverMemberActivity::dispatch((int) $profile->id, (int) $group->id, [
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => $follow['id'].'#undo',
                    'type' => 'Undo',
                    'actor' => $follow['actor'],
                    'object' => $follow,
                ], [$group->inbox_url])->onQueue(ActivityPubFanoutService::queue());
            }

            $member->delete();
            GroupService::delSelf($group->id, $member->profile_id);
        }

        return $members->count();
    }

    /**
     * @return array<string, mixed>
     */
    public static function follow(Group $group, GroupMember $member, Profile $profile): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $member->activity_id ?: GroupActivityBuilder::localUrl($group, '/follows/'.$member->id),
            'type' => 'Follow',
            'actor' => (string) $profile->permalink(),
            'object' => (string) $group->remote_url,
            'to' => [(string) $group->remote_url],
        ];
    }

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<int, string|null>  $extra
     */
    public static function send(Group $group, Profile $actor, array $activity, array $extra = []): void
    {
        if (! self::isRemote($group) || $actor->domain !== null || ! GroupFederationService::remote()) {
            return;
        }

        $inboxes = array_values(array_unique(array_filter([$group->inbox_url, ...$extra], fn ($inbox) => is_string($inbox) && $inbox !== '')));

        if ($inboxes === []) {
            return;
        }

        DeliverMemberActivity::dispatch((int) $actor->id, (int) $group->id, $activity, $inboxes)
            ->onQueue(ActivityPubFanoutService::queue());
    }

    public static function report(Group $group, Profile $reporter, GroupPost|GroupComment $item, string $summary): ?array
    {
        if (! self::isRemote($group) || $reporter->domain !== null || ! GroupFederationService::remote() || ! is_string($group->inbox_url) || $group->inbox_url === '') {
            return null;
        }

        $objectId = $item instanceof GroupComment
            ? GroupActivityBuilder::commentObjectId($group, $item)
            : GroupActivityBuilder::postObjectId($group, $item);

        $activity = GroupActivityBuilder::flag($group, $objectId, $reporter, $summary);

        self::send($group, $reporter, $activity);

        return $activity;
    }

    /**
     * @return array{host: string, software: string|null, url: string|null, posting_restricted: bool, style: string}|null
     */
    public static function details(Group $group): ?array
    {
        if ($group->local) {
            return null;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return [
            'host' => (string) $group->domain,
            'software' => is_string($metadata['software'] ?? null) ? (GroupPrivacyService::NAMES[$metadata['software']] ?? ucfirst($metadata['software'])) : null,
            'url' => is_string($metadata['url'] ?? null) ? $metadata['url'] : $group->remote_url,
            'posting_restricted' => (bool) ($metadata['posting_restricted'] ?? false),
            'style' => GroupDialectService::style($group),
        ];
    }
}
