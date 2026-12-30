<?php

namespace App\Services\Groups;

use App\Jobs\GroupsPipeline\GroupBusyNotifyPipeline;
use App\Jobs\GroupsPipeline\GroupPinNotifyPipeline;
use App\Jobs\GroupsPipeline\GroupPostNotifyPipeline;
use App\Jobs\GroupsPipeline\GroupThreadNotifyPipeline;
use App\Models\CustomEmoji;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupInvitation;
use App\Models\GroupLike;
use App\Models\GroupLikeDigest;
use App\Models\GroupMember;
use App\Models\GroupNotificationMute;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\StoryShare;
use App\Services\AccountService;
use App\Services\GroupService;
use App\Services\GroupStoryShareService;
use App\Services\NotificationService;
use App\Services\UserFilterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GroupNotificationService
{
    const TYPES = [
        'group:invite',
        'group:join:request',
        'group:join:approved',
        'group:like',
        'group:like:summary',
        'group:comment:like',
        'group:comment',
        'group:reply',
        'group:mention',
        'group:thread',
        'group:busy',
        'group:pin',
        'group:role',
        'group:post',
        'group:invite:accepted',
        'group:removed',
        'group:report',
        'group:milestone',
        'group:story',
    ];

    const KINDS = [
        'replies' => ['group:comment', 'group:reply', 'group:mention', 'group:thread'],
        'likes' => ['group:like', 'group:like:summary', 'group:comment:like'],
        'busy' => ['group:busy'],
        'requests' => ['group:join:request', 'group:report'],
    ];

    const BUNDLED = [
        'group:like' => GroupPost::class,
        'group:comment:like' => GroupComment::class,
        'group:thread' => GroupPost::class,
        'group:report' => Group::class,
        'group:story' => GroupPost::class,
    ];

    const HIDDEN = ['group:busy', 'group:removed', 'group:report', 'group:milestone'];

    const BUNDLE = 'since:';

    const FRESH_HOURS = 2;

    const THREAD_DAYS = 30;

    const FANOUT_CHUNK = 500;

    const SIDEBAR_LIMIT = 100;

    const BUSY_LEVELS = ['fewer' => 2.0, 'normal' => 1.0, 'more' => 0.5];

    const MILESTONES = [100, 500, 1000, 5000, 10000, 25000, 50000, 100000, 250000, 500000, 1000000];

    public static function notify(int $profileId, int $actorId, string $type, int $itemId, string $itemType, ?string $message = null): void
    {
        if ($profileId === $actorId || ! in_array($type, self::TYPES, true)) {
            return;
        }

        [$groupId, $postId] = self::context($itemId, $itemType);

        if (! GroupNotificationPreferences::allows($profileId, $actorId, $type, $groupId, $postId)) {
            return;
        }

        if ((self::BUNDLED[$type] ?? null) === $itemType) {
            self::bundle($profileId, $actorId, $type, $itemId, $itemType);

            return;
        }

        $exists = Notification::query()
            ->where('profile_id', $profileId)
            ->where('actor_id', $actorId)
            ->where('action', $type)
            ->where('item_id', $itemId)
            ->where('item_type', $itemType)
            ->whereNull('read_at')
            ->when($message !== null, fn ($query) => $query->where('message', $message))
            ->exists();

        if ($exists) {
            return;
        }

        $notification = NotificationService::createNotification($profileId, $actorId, $type, $itemId, $itemType);

        if ($message !== null) {
            $notification->setAttribute('message', $message);
            $notification->saveQuietly();
        }
    }

    protected static function bundle(int $profileId, int $actorId, string $type, int $itemId, string $itemType): void
    {
        if ($type === 'group:like' && GroupNotificationPreferences::likeMode($profileId) === 'daily') {
            return;
        }

        $open = Notification::query()
            ->where('profile_id', $profileId)
            ->where('action', $type)
            ->where('item_id', $itemId)
            ->where('item_type', $itemType)
            ->whereNull('read_at')
            ->orderByDesc('id')
            ->first();

        $since = $open && is_string($open->getAttribute('message')) && str_starts_with($open->getAttribute('message'), self::BUNDLE)
            ? $open->getAttribute('message')
            : self::BUNDLE.now()->subSecond()->toAtomString();

        if ($open) {
            NotificationService::del($profileId, $open->id);
            $open->delete();
        }

        $notification = NotificationService::createNotification($profileId, $actorId, $type, $itemId, $itemType);
        $notification->setAttribute('message', $since);
        $notification->saveQuietly();
    }

    public static function unliked(int $itemId, int $actorId, string $type = 'group:like'): void
    {
        $rows = Notification::query()
            ->where('action', $type)
            ->where('item_id', $itemId)
            ->where('item_type', self::BUNDLED[$type] ?? GroupPost::class)
            ->where('actor_id', $actorId)
            ->get();

        foreach ($rows as $row) {
            $since = self::since($row);
            $next = $since
                ? self::bundleItems($row, $since)->where('profile_id', '!=', $actorId)->orderByDesc('id')->value('profile_id')
                : null;

            if ($next) {
                $row->actor_id = (int) $next;
                $row->saveQuietly();
                NotificationService::setNotification($row);

                continue;
            }

            NotificationService::del($row->profile_id, $row->id);
            $row->delete();
        }
    }

    protected static function since(Notification $notification): ?Carbon
    {
        $message = $notification->getAttribute('message');

        if (! is_string($message) || ! str_starts_with($message, self::BUNDLE)) {
            return null;
        }

        try {
            return Carbon::parse(substr($message, strlen(self::BUNDLE)));
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function bundleItems(Notification $notification, Carbon $since): Builder
    {
        $query = match ($notification->action) {
            'group:comment:like' => GroupLike::query()->where('comment_id', $notification->item_id),
            'group:thread' => GroupComment::query()->where('status_id', $notification->item_id),
            'group:report' => GroupReport::query()->where('group_id', $notification->item_id),
            'group:story' => StoryShare::query()->where('group_post_id', $notification->item_id),
            default => GroupLike::query()->where('status_id', $notification->item_id)->whereNull('comment_id'),
        };

        $query->where('profile_id', '!=', $notification->profile_id)->where('created_at', '>=', $since);

        if ($notification->read_at) {
            $query->where('created_at', '<=', $notification->read_at);
        }

        return $query;
    }

    public static function newPost(GroupPost $post): void
    {
        if ($post->created_at && $post->created_at->lt(now()->subHours(self::FRESH_HOURS))) {
            return;
        }

        GroupPostNotifyPipeline::dispatch((int) $post->id)->onQueue('groups');
    }

    public static function fanOut(GroupPost $post): int
    {
        if ($post->created_at && $post->created_at->lt(now()->subHours(self::FRESH_HOURS))) {
            return 0;
        }

        $sent = 0;

        GroupMember::query()
            ->where('group_id', $post->group_id)
            ->where('join_request', false)
            ->whereIn('notify_level', ['everything', 'custom'])
            ->where('profile_id', '!=', $post->profile_id)
            ->select(['id', 'profile_id', 'notify_level', 'notify_types'])
            ->chunkById(500, function (Collection $members) use ($post, &$sent) {
                $local = Profile::query()
                    ->whereIn('id', $members->pluck('profile_id')->all())
                    ->whereNull('domain')
                    ->whereNull('status')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($members as $member) {
                    $pid = (int) $member->profile_id;
                    $types = GroupNotificationPreferences::groupTypes($pid, (string) $member->notify_level, $member->notify_types);

                    if (! in_array($pid, $local, true) || ! ($types['posts'] ?? false)) {
                        continue;
                    }

                    self::notify($pid, (int) $post->profile_id, 'group:post', (int) $post->id, GroupPost::class);
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * @param  array<int, Profile>  $mentions
     */
    public static function posted(Group $group, GroupPost $post, array $mentions = []): void
    {
        self::newPost($post);
        self::mention($group, (int) $post->profile_id, $mentions, (int) $post->id, GroupPost::class, $post->created_at);
    }

    /**
     * @param  array<int, Profile>  $mentions
     */
    public static function commented(Group $group, GroupPost $post, GroupComment $comment, ?GroupComment $parent, array $mentions = []): void
    {
        $author = (int) $comment->profile_id;
        $told = [$author, (int) $post->profile_id];

        if ($parent) {
            self::notify((int) $parent->profile_id, $author, 'group:reply', (int) $comment->id, GroupComment::class);
            $told[] = (int) $parent->profile_id;
        }

        if (! $parent || (int) $parent->profile_id !== (int) $post->profile_id) {
            self::notify((int) $post->profile_id, $author, 'group:comment', (int) $comment->id, GroupComment::class);
        }

        $mentioned = self::mention($group, $author, $mentions, (int) $comment->id, GroupComment::class, $comment->created_at, $told);

        if (self::fresh($comment->created_at)) {
            GroupThreadNotifyPipeline::dispatch((int) $comment->id, array_values(array_unique([...$told, ...$mentioned])))->onQueue('groups');
            self::busy($post);
        }
    }

    public static function postLiked(GroupPost $post, int $actorId): void
    {
        self::notify((int) $post->profile_id, $actorId, 'group:like', (int) $post->id, GroupPost::class);
        self::busy($post);
    }

    public static function commentLiked(GroupComment $comment, int $actorId): void
    {
        self::notify((int) $comment->profile_id, $actorId, 'group:comment:like', (int) $comment->id, GroupComment::class);
    }

    protected static function fresh(mixed $createdAt): bool
    {
        return ! $createdAt instanceof \DateTimeInterface || Carbon::instance($createdAt)->gte(now()->subHours(self::FRESH_HOURS));
    }

    /**
     * @param  array<int, Profile>  $mentions
     * @param  array<int, int>  $skip
     * @return array<int, int>
     */
    public static function mention(Group $group, int $authorId, array $mentions, int $itemId, string $itemType, mixed $createdAt = null, array $skip = []): array
    {
        if (! self::fresh($createdAt)) {
            return [];
        }

        $sent = [];

        foreach ($mentions as $profile) {
            $pid = (int) $profile->id;

            if ($profile->domain !== null || $profile->status !== null || in_array($pid, [$authorId, ...$skip, ...$sent], true)) {
                continue;
            }

            if ($group->is_private && ! GroupService::isMember($group->id, $pid)) {
                continue;
            }

            self::notify($pid, $authorId, 'group:mention', $itemId, $itemType);
            $sent[] = $pid;
        }

        return $sent;
    }

    /**
     * @param  array<int, mixed>  $hrefs
     * @return array<int, Profile>
     */
    public static function localProfiles(array $hrefs): array
    {
        $host = strtolower((string) config('pixelfed.domain.app'));
        $names = [];

        foreach (array_slice($hrefs, 0, 20) as $href) {
            if (! is_string($href) || strtolower((string) parse_url($href, PHP_URL_HOST)) !== $host) {
                continue;
            }

            $path = trim((string) parse_url($href, PHP_URL_PATH), '/');

            if (preg_match('#^(?:users/|@)?([A-Za-z0-9_.-]{1,30})$#', $path, $match)) {
                $names[] = strtolower($match[1]);
            }
        }

        if ($names === []) {
            return [];
        }

        return Profile::query()
            ->whereNull('domain')
            ->whereNull('status')
            ->whereIn('username', array_values(array_unique($names)))
            ->get()
            ->all();
    }

    /**
     * @param  array<int, int>  $skip
     */
    public static function threadFanOut(GroupComment $comment, array $skip): int
    {
        $post = GroupPost::query()->find($comment->status_id);

        if (! $post) {
            return 0;
        }

        $skip = array_map('intval', $skip);
        $recipients = GroupComment::query()
            ->where('status_id', $post->id)
            ->where('id', '<', $comment->id)
            ->where('created_at', '>=', now()->subDays(self::THREAD_DAYS))
            ->whereNotIn('profile_id', $skip)
            ->distinct()
            ->limit(self::FANOUT_CHUNK)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $local = $recipients
            ? Profile::query()->whereIn('id', $recipients)->whereNull('domain')->whereNull('status')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        foreach ($local as $pid) {
            self::notify($pid, (int) $comment->profile_id, 'group:thread', (int) $post->id, GroupPost::class);
        }

        return count($local);
    }

    /**
     * @return array{comments: int, likes: int, thread: int, minutes: int}
     */
    public static function busyThresholds(int $members): array
    {
        $config = (array) config('groups.notifications.busy', []);
        $scale = (array) ($config['per_thousand'] ?? []);
        $factor = self::BUSY_LEVELS[(string) config_cache('groups.notifications.busy_level')] ?? 1.0;
        $pick = fn (string $key, int $base) => max(2, (int) ceil($factor * max((int) ($config[$key] ?? $base), (int) ceil($members * (float) ($scale[$key] ?? 0) / 1000))));

        return [
            'comments' => $pick('comments', 10),
            'likes' => $pick('likes', 25),
            'thread' => $pick('thread', 25),
            'minutes' => max(5, (int) ($config['minutes'] ?? 60)),
        ];
    }

    public static function busy(GroupPost $post): void
    {
        $ownKey = 'pf:groups:busy:own:'.$post->id;
        $threadKey = 'pf:groups:busy:thread:'.$post->id;

        if (Cache::has($ownKey) && Cache::has($threadKey)) {
            return;
        }

        $group = GroupApiService::group((int) $post->group_id);
        $limits = self::busyThresholds((int) ($group['member_count'] ?? 0));
        $since = now()->subMinutes($limits['minutes']);
        $comments = GroupComment::query()->where('status_id', $post->id)->where('created_at', '>=', $since)->count();

        if (! Cache::has($ownKey)) {
            $likes = GroupLike::query()->where('status_id', $post->id)->whereNull('comment_id')->where('created_at', '>=', $since)->count();

            if (($comments >= $limits['comments'] || $likes >= $limits['likes']) && Cache::add($ownKey, 1, now()->addDays(7))) {
                $actor = GroupComment::query()->where('status_id', $post->id)->orderByDesc('id')->value('profile_id') ?? $post->profile_id;
                self::busyNotice((int) $post->profile_id, (int) $actor, $post, ['own' => true, 'comments' => $comments, 'likes' => $likes, 'minutes' => $limits['minutes']]);
            }
        }

        if (! Cache::has($threadKey) && $comments >= $limits['thread'] && Cache::add($threadKey, 1, now()->addDays(7))) {
            GroupBusyNotifyPipeline::dispatch((int) $post->id, $comments, $limits['minutes'])->onQueue('groups');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function busyNotice(int $profileId, int $actorId, GroupPost $post, array $data): void
    {
        if ($profileId === $actorId) {
            $actorId = (int) (GroupComment::query()->where('status_id', $post->id)->where('profile_id', '!=', $profileId)->orderByDesc('id')->value('profile_id') ?? 0);
        }

        $already = Notification::query()
            ->where('profile_id', $profileId)
            ->where('action', 'group:busy')
            ->where('item_id', $post->id)
            ->where('item_type', GroupPost::class)
            ->exists();

        if ($already || $actorId === 0 || ! Profile::query()->whereKey($profileId)->whereNull('domain')->exists()) {
            return;
        }

        self::notify($profileId, $actorId, 'group:busy', (int) $post->id, GroupPost::class, (string) json_encode($data));
    }

    public static function busyFanOut(GroupPost $post, int $comments, int $minutes): int
    {
        $actor = (int) (GroupComment::query()->where('status_id', $post->id)->orderByDesc('id')->value('profile_id') ?? 0);
        $recipients = GroupComment::query()
            ->where('status_id', $post->id)
            ->where('created_at', '>=', now()->subDays(self::THREAD_DAYS))
            ->where('profile_id', '!=', $post->profile_id)
            ->distinct()
            ->limit(self::FANOUT_CHUNK)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($recipients as $pid) {
            self::busyNotice($pid, $actor, $post, ['own' => false, 'comments' => $comments, 'minutes' => $minutes]);
        }

        return count($recipients);
    }

    public static function pinned(GroupPost $post, int $actorId): void
    {
        GroupPinNotifyPipeline::dispatch((int) $post->id, $actorId)->onQueue('groups');
    }

    public static function unpinned(GroupPost $post): void
    {
        self::forget('group:pin', (int) $post->id, GroupPost::class);
    }

    public static function pinFanOut(GroupPost $post, int $actorId, int $after = 0): ?int
    {
        if (! $post->pinned_at) {
            return null;
        }

        $members = GroupMember::query()
            ->where('group_id', $post->group_id)
            ->where('join_request', false)
            ->where('id', '>', $after)
            ->whereNotIn('profile_id', [$actorId])
            ->orderBy('id')
            ->limit(self::FANOUT_CHUNK)
            ->get(['id', 'profile_id']);

        $local = Profile::query()
            ->whereIn('id', $members->pluck('profile_id')->all())
            ->whereNull('domain')
            ->whereNull('status')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($local as $pid) {
            self::notify($pid, $actorId, 'group:pin', (int) $post->id, GroupPost::class);
        }

        return $members->count() === self::FANOUT_CHUNK ? (int) $members->last()->id : null;
    }

    public static function inviteAccepted(GroupInvitation $invite, int $profileId): void
    {
        self::notify((int) $invite->from_profile_id, $profileId, 'group:invite:accepted', (int) $invite->group_id, Group::class);
    }

    public static function removed(Group $group, GroupPost|GroupComment $item, int $actorId, ?string $reason = null): void
    {
        $author = (int) $item->profile_id;

        if ($author === $actorId || ! Profile::query()->whereKey($author)->whereNull('domain')->exists()) {
            return;
        }

        $text = GroupApiService::plain($item instanceof GroupPost ? ($item->title ?: $item->caption) : $item->caption);
        $message = (string) json_encode([
            'id' => (string) $item->id,
            'kind' => $item instanceof GroupPost ? 'post' : 'comment',
            'excerpt' => $text ? Str::limit(preg_replace('/\s+/', ' ', $text), 80) : null,
            'reason' => $reason,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        self::notify($author, $actorId, 'group:removed', (int) $group->id, Group::class, $message);
    }

    public static function reportReason(Group $group, string $itemType, int|string $itemId): ?string
    {
        $type = GroupReport::query()
            ->where('group_id', $group->id)
            ->where('item_type', $itemType)
            ->where('item_id', (string) $itemId)
            ->whereNotNull('type')
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->orderByDesc('total')
            ->value('type');

        return is_string($type) ? $type : null;
    }

    public static function reported(Group $group, int $reporterId): void
    {
        GroupMember::query()
            ->where('group_id', $group->id)
            ->where('join_request', false)
            ->whereIn('role', GroupApiService::MODERATOR_ROLES)
            ->pluck('profile_id')
            ->each(fn ($pid) => self::notify((int) $pid, $reporterId, 'group:report', (int) $group->id, Group::class));
    }

    public static function grew(int $groupId, int $actorId): void
    {
        if (! (bool) config_cache('groups.notifications.milestones_enabled')) {
            return;
        }

        $group = Group::query()->whereKey($groupId)->where('local', true)->whereNull('status')->first(['id', 'local', 'status']);

        if (! $group) {
            return;
        }

        $count = GroupMember::query()->where('group_id', $groupId)->where('join_request', false)->count();
        $reached = collect((array) config('groups.notifications.milestones', self::MILESTONES))
            ->map(fn ($value) => (int) $value)
            ->filter(fn (int $value) => $value > 0 && $value <= $count)
            ->max();

        if (! $reached || $count > $reached + max(5, (int) ceil($reached * 0.02))) {
            return;
        }

        $sent = Notification::query()
            ->where('action', 'group:milestone')
            ->where('item_id', $groupId)
            ->where('item_type', Group::class)
            ->where('message', (string) $reached)
            ->exists();

        if ($sent || ! Cache::add('pf:groups:milestone:'.$groupId.':'.$reached, 1, now()->addMinutes(10))) {
            return;
        }

        GroupMember::query()
            ->where('group_id', $groupId)
            ->where('join_request', false)
            ->whereIn('role', GroupApiService::ADMIN_ROLES)
            ->pluck('profile_id')
            ->each(fn ($pid) => self::notify((int) $pid, $actorId, 'group:milestone', $groupId, Group::class, (string) $reached));
    }

    public static function notifyAdmins(Group $group, int $actorId, string $type): void
    {
        GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(false)
            ->whereIn('role', ['founder', 'admin'])
            ->pluck('profile_id')
            ->each(fn ($pid) => self::notify((int) $pid, $actorId, $type, (int) $group->id, Group::class));
    }

    public static function forget(string $type, int $itemId, string $itemType, ?int $actorId = null, ?int $profileId = null): void
    {
        $query = Notification::whereAction($type)
            ->whereItemId($itemId)
            ->whereItemType($itemType)
            ->when($actorId, fn ($q) => $q->whereActorId($actorId))
            ->when($profileId, fn ($q) => $q->whereProfileId($profileId));

        $rows = $query->get(['id', 'profile_id']);

        if ($rows->isEmpty()) {
            return;
        }

        foreach ($rows as $row) {
            NotificationService::del($row->profile_id, $row->id);
        }

        Notification::whereIn('id', $rows->pluck('id')->all())->delete();
    }

    public static function forgetPost(GroupPost $post, Collection $commentIds): void
    {
        foreach (['group:like', 'group:like:summary', 'group:post', 'group:mention', 'group:thread', 'group:busy', 'group:pin'] as $type) {
            self::forget($type, (int) $post->id, GroupPost::class);
        }

        GroupNotificationMute::query()->where('post_id', $post->id)->delete();

        self::forgetComments($commentIds);
    }

    /**
     * @param  iterable<int|string>  $commentIds
     */
    public static function forgetComments(iterable $commentIds): void
    {
        foreach ($commentIds as $id) {
            foreach (['group:comment', 'group:reply', 'group:mention', 'group:comment:like'] as $type) {
                self::forget($type, (int) $id, GroupComment::class);
            }
        }
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    public static function context(int $itemId, string $itemType): array
    {
        return match ($itemType) {
            Group::class => [$itemId, null],
            GroupPost::class => (function () use ($itemId) {
                $groupId = GroupPost::query()->whereKey($itemId)->value('group_id');

                return [$groupId ? (int) $groupId : null, $itemId];
            })(),
            GroupComment::class => (function () use ($itemId) {
                $comment = GroupComment::query()->whereKey($itemId)->first(['id', 'group_id', 'status_id']);

                return $comment ? [(int) $comment->group_id, (int) $comment->status_id] : [null, null];
            })(),
            default => [null, null],
        };
    }

    public static function query(int $profileId, ?string $kind = null, ?int $groupId = null): Builder
    {
        $actions = $kind !== null && isset(self::KINDS[$kind]) ? self::KINDS[$kind] : self::TYPES;

        $query = Notification::query()
            ->where('profile_id', $profileId)
            ->whereIn('action', $actions);

        if ($groupId) {
            $query->where(function (Builder $query) use ($groupId) {
                $query->where(fn (Builder $q) => $q->where('item_type', Group::class)->where('item_id', $groupId))
                    ->orWhere(fn (Builder $q) => $q->where('item_type', GroupPost::class)->whereIn('item_id', GroupPost::query()->select('id')->where('group_id', $groupId)))
                    ->orWhere(fn (Builder $q) => $q->where('item_type', GroupComment::class)->whereIn('item_id', GroupComment::query()->select('id')->where('group_id', $groupId)));
            });
        }

        return $query;
    }

    /**
     * @return array{notifications: int, invites: int}
     */
    public static function counts(int $profileId): array
    {
        return [
            'notifications' => self::query($profileId)
                ->whereNull('read_at')
                ->where('action', '!=', 'group:invite')
                ->count(),
            'invites' => GroupInvitation::whereToProfileId($profileId)
                ->join('groups', 'groups.id', '=', 'group_invitations.group_id')
                ->whereNull('groups.status')
                ->whereNull('groups.deleted_at')
                ->whereNotIn(
                    'group_invitations.group_id',
                    GroupMember::select('group_id')->whereProfileId($profileId)->whereJoinRequest(false)
                )
                ->count(),
        ];
    }

    /**
     * @return array{kinds: array<string, int>, staff: bool, groups: array<int, array<string, mixed>>}
     */
    public static function summary(int $profileId): array
    {
        $unread = self::query($profileId)
            ->whereNull('read_at')
            ->where('action', '!=', 'group:invite')
            ->orderByDesc('id')
            ->limit(1000)
            ->get(['id', 'action', 'item_id', 'item_type']);

        $postGroups = GroupPost::query()
            ->whereIn('id', $unread->where('item_type', GroupPost::class)->pluck('item_id')->unique()->all())
            ->pluck('group_id', 'id');
        $commentGroups = GroupComment::query()
            ->whereIn('id', $unread->where('item_type', GroupComment::class)->pluck('item_id')->unique()->all())
            ->pluck('group_id', 'id');

        $kinds = ['all' => 0] + array_fill_keys(array_keys(self::KINDS), 0);
        $byGroup = [];

        foreach ($unread as $row) {
            $gid = match ($row->item_type) {
                Group::class => $row->item_id,
                GroupPost::class => $postGroups->get($row->item_id),
                GroupComment::class => $commentGroups->get($row->item_id),
                default => null,
            };

            if (! $gid) {
                continue;
            }

            $kinds['all']++;
            $byGroup[(int) $gid] = ($byGroup[(int) $gid] ?? 0) + 1;

            foreach (self::KINDS as $kind => $actions) {
                if (in_array($row->action, $actions, true)) {
                    $kinds[$kind]++;
                }
            }
        }

        $members = GroupMember::query()
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->orderByDesc('updated_at')
            ->limit(self::SIDEBAR_LIMIT)
            ->get(['id', 'group_id', 'role', 'notify_level', 'notify_types']);

        $staff = $members->contains(fn (GroupMember $member) => in_array($member->role, GroupApiService::MODERATOR_ROLES, true));

        $groups = $members
            ->map(function (GroupMember $member) use ($byGroup) {
                $group = GroupApiService::group((int) $member->group_id);

                if (! $group) {
                    return null;
                }

                return [
                    'group' => GroupApiService::groupSummary($group),
                    'unread' => $byGroup[(int) $member->group_id] ?? 0,
                    'level' => in_array($member->notify_level, GroupNotificationPreferences::LEVELS, true) ? $member->notify_level : 'default',
                ];
            })
            ->filter()
            ->sort(fn ($a, $b) => [$b['unread'], $a['group']['name']] <=> [$a['unread'], $b['group']['name']])
            ->values()
            ->all();

        return ['kinds' => $kinds, 'staff' => $staff, 'groups' => $groups];
    }

    public static function sendDigest(GroupLikeDigest $digest): bool
    {
        $profileId = (int) $digest->profile_id;
        $since = $digest->sent_at;

        if (! Profile::query()->whereKey($profileId)->whereNull('domain')->whereNull('status')->exists()) {
            $digest->delete();
            GroupNotificationPreferences::forget($profileId);

            return false;
        }

        $digest->sent_at = now();
        $digest->save();

        if (! (GroupNotificationPreferences::defaults($profileId)['likes'] ?? true)) {
            return false;
        }

        $quiet = GroupNotificationPreferences::quietGroups($profileId, 'likes');
        $muted = GroupNotificationMute::query()->where('profile_id', $profileId)->pluck('post_id')->all();
        $filtered = array_values(array_unique(array_merge(
            array_map('intval', UserFilterService::mutes($profileId)),
            array_map('intval', UserFilterService::blocks($profileId)),
        )));

        $base = fn () => GroupLike::query()
            ->join('group_posts', 'group_posts.id', '=', 'group_likes.status_id')
            ->where('group_posts.profile_id', $profileId)
            ->whereNull('group_likes.comment_id')
            ->where('group_likes.profile_id', '!=', $profileId)
            ->where('group_likes.created_at', '>', $since)
            ->when($quiet, fn ($query) => $query->whereNotIn('group_likes.group_id', $quiet))
            ->when($muted, fn ($query) => $query->whereNotIn('group_likes.status_id', $muted))
            ->when($filtered, fn ($query) => $query->whereNotIn('group_likes.profile_id', $filtered));

        $likes = $base()->count();

        if ($likes === 0) {
            return false;
        }

        $posts = $base()->distinct()->count('group_likes.status_id');
        $groups = $base()->distinct()->count('group_likes.group_id');
        $top = $base()
            ->selectRaw('group_likes.status_id, count(*) as total, max(group_likes.id) as latest')
            ->groupBy('group_likes.status_id')
            ->orderByDesc('total')
            ->orderByDesc('latest')
            ->first();
        $actor = $base()->orderByDesc('group_likes.id')->value('group_likes.profile_id');

        if (! $top || ! $actor) {
            return false;
        }

        $notification = NotificationService::createNotification($profileId, (int) $actor, 'group:like:summary', (int) $top->getAttribute('status_id'), GroupPost::class);
        $notification->setAttribute('message', json_encode(['likes' => $likes, 'posts' => $posts, 'groups' => $groups]));
        $notification->saveQuietly();

        return true;
    }

    public static function present(iterable $notifications): array
    {
        $notifications = collect($notifications)->values();

        $postIds = $notifications->where('item_type', GroupPost::class)->pluck('item_id')->unique()->all();
        $commentIds = $notifications->where('item_type', GroupComment::class)->pluck('item_id')->unique()->all();

        $posts = $postIds ? GroupPost::whereIn('id', $postIds)->get()->keyBy('id') : collect();
        $comments = $commentIds ? GroupComment::whereIn('id', $commentIds)->get()->keyBy('id') : collect();

        return $notifications
            ->map(function (Notification $n) use ($posts, $comments) {
                $hidden = in_array($n->action, self::HIDDEN, true);
                $account = $hidden ? null : AccountService::get($n->actor_id, true);

                if (! $hidden && ! $account) {
                    return null;
                }

                $groupId = null;
                $postId = null;
                $commentId = null;
                $threadId = null;
                $excerpt = null;
                $author = null;

                if ($n->item_type === Group::class) {
                    $groupId = $n->item_id;
                } elseif ($n->item_type === GroupPost::class) {
                    $post = $posts->get($n->item_id);
                    if (! $post) {
                        return null;
                    }
                    $groupId = $post->group_id;
                    $postId = $post->id;
                    $excerpt = self::excerpt($post->title ?: $post->caption);
                    $author = (int) $post->profile_id;
                } elseif ($n->item_type === GroupComment::class) {
                    $comment = $comments->get($n->item_id);
                    if (! $comment) {
                        return null;
                    }
                    $groupId = $comment->group_id;
                    $postId = $comment->status_id;
                    $commentId = $comment->id;
                    $threadId = $comment->in_reply_to_id ?: $comment->id;
                    $excerpt = self::excerpt($comment->caption);
                    $author = (int) $comment->profile_id;
                }

                $group = $groupId ? GroupApiService::group($groupId) : null;

                if (! $group) {
                    return null;
                }

                [$actors, $count] = $account ? self::bundled($n, $account) : [[], self::bundleCount($n)];
                $detail = self::detail($n);
                $emojiText = trim(($excerpt ?? '')."\n".(string) ($detail['excerpt'] ?? ''));

                return [
                    'id' => (string) $n->id,
                    'type' => $n->action,
                    'kind' => self::kindOf((string) $n->action),
                    'created_at' => $n->created_at?->toAtomString(),
                    'read' => $n->read_at !== null,
                    'account' => $account,
                    'accounts' => $actors,
                    'count' => $count,
                    'group' => GroupApiService::groupSummary($group),
                    'post_id' => $postId ? (string) $postId : null,
                    'comment_id' => $commentId ? (string) $commentId : null,
                    'thread_id' => $threadId ? (string) $threadId : null,
                    'excerpt' => $excerpt,
                    'emojis' => $emojiText === '' ? [] : CustomEmoji::scan($emojiText, false, CustomEmoji::domainFor($author)),
                    'role' => $n->action === 'group:role' ? $n->getAttribute('message') : null,
                    'summary' => $n->action === 'group:like:summary' ? self::digestCounts($n) : null,
                    'busy' => $n->action === 'group:busy' ? $detail : null,
                    'removed' => $n->action === 'group:removed' ? $detail : null,
                    'reasons' => $n->action === 'group:report' ? self::reportReasons($n) : null,
                    'milestone' => $n->action === 'group:milestone' ? (int) $n->getAttribute('message') : null,
                    'story' => $n->action === GroupStoryShareService::ACTION && $postId ? GroupStoryShareService::latest((int) $postId, (int) $n->actor_id) : null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $account
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    protected static function bundled(Notification $notification, array $account): array
    {
        $since = isset(self::BUNDLED[(string) $notification->action]) ? self::since($notification) : null;

        if (! $since) {
            return [[$account], 1];
        }

        $items = self::bundleItems($notification, $since);
        $count = self::bundleTotal($notification, $items);
        $ids = (clone $items)->orderByDesc('id')->limit(10)->pluck('profile_id')->map(fn ($id) => (int) $id)->unique()->take(2)->all();
        $actors = collect($ids)->map(fn ($id) => AccountService::get($id, true))->filter()->values()->all();

        return [$actors ?: [$account], max($count, 1)];
    }

    protected static function bundleCount(Notification $notification): int
    {
        $since = isset(self::BUNDLED[(string) $notification->action]) ? self::since($notification) : null;

        return $since ? max(self::bundleTotal($notification, self::bundleItems($notification, $since)), 1) : 1;
    }

    protected static function bundleTotal(Notification $notification, Builder $items): int
    {
        return $notification->action === GroupStoryShareService::ACTION
            ? (clone $items)->distinct()->count('profile_id')
            : (clone $items)->count();
    }

    /**
     * @return array<int, string>
     */
    protected static function reportReasons(Notification $notification): array
    {
        $since = self::since($notification);

        if (! $since) {
            return [];
        }

        return self::bundleItems($notification, $since)
            ->whereNotNull('type')
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->orderByDesc('total')
            ->limit(2)
            ->pluck('type')
            ->map(fn ($type) => (string) $type)
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected static function detail(Notification $notification): ?array
    {
        if (! in_array($notification->action, ['group:busy', 'group:removed'], true)) {
            return null;
        }

        $data = json_decode((string) $notification->getAttribute('message'), true);

        if (! is_array($data)) {
            return null;
        }

        return $notification->action === 'group:busy'
            ? [
                'own' => (bool) ($data['own'] ?? false),
                'comments' => (int) ($data['comments'] ?? 0),
                'likes' => (int) ($data['likes'] ?? 0),
                'minutes' => (int) ($data['minutes'] ?? 60),
            ]
            : [
                'kind' => ($data['kind'] ?? 'post') === 'comment' ? 'comment' : 'post',
                'excerpt' => is_string($data['excerpt'] ?? null) ? $data['excerpt'] : null,
                'reason' => is_string($data['reason'] ?? null) ? $data['reason'] : null,
            ];
    }

    /**
     * @return array{likes: int, posts: int, groups: int}|null
     */
    protected static function digestCounts(Notification $notification): ?array
    {
        $data = json_decode((string) $notification->getAttribute('message'), true);

        if (! is_array($data)) {
            return null;
        }

        return [
            'likes' => (int) ($data['likes'] ?? 0),
            'posts' => (int) ($data['posts'] ?? 0),
            'groups' => (int) ($data['groups'] ?? 0),
        ];
    }

    public static function kindOf(string $action): ?string
    {
        foreach (self::KINDS as $kind => $actions) {
            if (in_array($action, $actions, true)) {
                return $kind;
            }
        }

        return null;
    }

    protected static function excerpt(?string $text): ?string
    {
        $plain = GroupApiService::plain($text);

        return $plain ? Str::limit(preg_replace('/\s+/', ' ', $plain), 120) : null;
    }
}
