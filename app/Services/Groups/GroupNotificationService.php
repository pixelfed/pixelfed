<?php

namespace App\Services\Groups;

use App\Jobs\GroupsPipeline\GroupPostNotifyPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupInvitation;
use App\Models\GroupLike;
use App\Models\GroupLikeDigest;
use App\Models\GroupMember;
use App\Models\GroupNotificationMute;
use App\Models\GroupPost;
use App\Models\Notification;
use App\Models\Profile;
use App\Services\AccountService;
use App\Services\NotificationService;
use App\Services\UserFilterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GroupNotificationService
{
    const TYPES = [
        'group:invite',
        'group:join:request',
        'group:join:approved',
        'group:like',
        'group:like:summary',
        'group:comment',
        'group:reply',
        'group:role',
        'group:post',
    ];

    const KINDS = [
        'replies' => ['group:comment', 'group:reply'],
        'likes' => ['group:like', 'group:like:summary'],
        'requests' => ['group:join:request'],
    ];

    const STAFF_KINDS = ['requests'];

    const BUNDLE = 'since:';

    const FRESH_HOURS = 2;

    const SIDEBAR_LIMIT = 100;

    public static function notify(int $profileId, int $actorId, string $type, int $itemId, string $itemType, ?string $message = null): void
    {
        if ($profileId === $actorId || ! in_array($type, self::TYPES, true)) {
            return;
        }

        [$groupId, $postId] = self::context($itemId, $itemType);

        if (! GroupNotificationPreferences::allows($profileId, $actorId, $type, $groupId, $postId)) {
            return;
        }

        if ($type === 'group:like' && $itemType === GroupPost::class) {
            self::bundleLike($profileId, $actorId, $itemId);

            return;
        }

        $exists = Notification::whereProfileId($profileId)
            ->whereActorId($actorId)
            ->whereAction($type)
            ->whereItemId($itemId)
            ->whereItemType($itemType)
            ->whereNull('read_at')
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

    protected static function bundleLike(int $profileId, int $actorId, int $postId): void
    {
        if (GroupNotificationPreferences::likeMode($profileId) === 'daily') {
            return;
        }

        $open = Notification::query()
            ->where('profile_id', $profileId)
            ->where('action', 'group:like')
            ->where('item_id', $postId)
            ->where('item_type', GroupPost::class)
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

        $notification = NotificationService::createNotification($profileId, $actorId, 'group:like', $postId, GroupPost::class);
        $notification->setAttribute('message', $since);
        $notification->saveQuietly();
    }

    public static function unliked(int $postId, int $actorId): void
    {
        $rows = Notification::query()
            ->where('action', 'group:like')
            ->where('item_id', $postId)
            ->where('item_type', GroupPost::class)
            ->where('actor_id', $actorId)
            ->get();

        foreach ($rows as $row) {
            $since = self::since($row);
            $next = $since
                ? self::bundleLikes($row, $since)->where('profile_id', '!=', $actorId)->orderByDesc('id')->value('profile_id')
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

    /**
     * @return Builder<GroupLike>
     */
    protected static function bundleLikes(Notification $notification, Carbon $since): Builder
    {
        $query = GroupLike::query()
            ->where('status_id', $notification->item_id)
            ->whereNull('comment_id')
            ->where('profile_id', '!=', $notification->profile_id)
            ->where('created_at', '>=', $since);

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
        self::forget('group:like', (int) $post->id, GroupPost::class);
        self::forget('group:like:summary', (int) $post->id, GroupPost::class);
        self::forget('group:post', (int) $post->id, GroupPost::class);
        GroupNotificationMute::query()->where('post_id', $post->id)->delete();

        foreach ($commentIds as $id) {
            self::forget('group:comment', (int) $id, GroupComment::class);
            self::forget('group:reply', (int) $id, GroupComment::class);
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
                $account = AccountService::get($n->actor_id, true);

                if (! $account) {
                    return null;
                }

                $groupId = null;
                $postId = null;
                $commentId = null;
                $excerpt = null;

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
                } elseif ($n->item_type === GroupComment::class) {
                    $comment = $comments->get($n->item_id);
                    if (! $comment) {
                        return null;
                    }
                    $groupId = $comment->group_id;
                    $postId = $comment->status_id;
                    $commentId = $comment->id;
                    $excerpt = self::excerpt($comment->caption);
                }

                $group = $groupId ? GroupApiService::group($groupId) : null;

                if (! $group) {
                    return null;
                }

                [$actors, $count] = self::likers($n, $account);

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
                    'excerpt' => $excerpt,
                    'role' => $n->action === 'group:role' ? $n->getAttribute('message') : null,
                    'summary' => $n->action === 'group:like:summary' ? self::digestCounts($n) : null,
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
    protected static function likers(Notification $notification, array $account): array
    {
        $since = $notification->action === 'group:like' ? self::since($notification) : null;

        if (! $since) {
            return [[$account], 1];
        }

        $likes = self::bundleLikes($notification, $since);
        $count = (clone $likes)->count();
        $ids = (clone $likes)->orderByDesc('id')->limit(2)->pluck('profile_id')->all();
        $actors = collect($ids)->map(fn ($id) => AccountService::get((int) $id, true))->filter()->values()->all();

        return [$actors ?: [$account], max($count, 1)];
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
