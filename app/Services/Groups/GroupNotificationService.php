<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Notification;
use App\Services\AccountService;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GroupNotificationService
{
    const TYPES = [
        'group:invite',
        'group:join:request',
        'group:join:approved',
        'group:like',
        'group:comment',
        'group:reply',
        'group:role',
    ];

    public static function notify(int $profileId, int $actorId, string $type, int $itemId, string $itemType, ?string $message = null): void
    {
        if ($profileId === $actorId || ! in_array($type, self::TYPES, true)) {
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

        foreach ($commentIds as $id) {
            self::forget('group:comment', (int) $id, GroupComment::class);
            self::forget('group:reply', (int) $id, GroupComment::class);
        }
    }

    public static function query(int $profileId): Builder
    {
        return Notification::whereProfileId($profileId)->whereIn('action', self::TYPES);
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
                    $excerpt = self::excerpt($post->caption);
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

                return [
                    'id' => (string) $n->id,
                    'type' => $n->action,
                    'created_at' => $n->created_at?->toAtomString(),
                    'read' => $n->read_at !== null,
                    'account' => $account,
                    'group' => GroupApiService::groupSummary($group),
                    'post_id' => $postId ? (string) $postId : null,
                    'comment_id' => $commentId ? (string) $commentId : null,
                    'excerpt' => $excerpt,
                    'role' => $n->action === 'group:role' ? $n->getAttribute('message') : null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected static function excerpt(?string $text): ?string
    {
        $plain = GroupApiService::plain($text);

        return $plain ? Str::limit(preg_replace('/\s+/', ' ', $plain), 120) : null;
    }
}
