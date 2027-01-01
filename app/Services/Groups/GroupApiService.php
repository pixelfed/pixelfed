<?php

namespace App\Services\Groups;

use App\Models\CustomEmoji;
use App\Models\Group;
use App\Models\GroupCategory;
use App\Models\GroupComment;
use App\Models\GroupHashtag;
use App\Models\GroupLike;
use App\Models\GroupMember;
use App\Models\GroupPostHashtag;
use App\Services\AccountService;
use App\Services\GroupService;
use App\Services\GroupStoryShareService;
use App\Services\UserFilterService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GroupApiService
{
    const CACHE_KEY = 'pf:services:groups:api:';

    const POST_TYPES = ['text', 'photo'];

    const MODERATOR_ROLES = ['founder', 'admin', 'moderator'];

    const MEDIA_LAYOUTS = ['strip', 'collage', 'carousel', 'thumbnails', 'photo'];

    const ADMIN_ROLES = ['founder', 'admin'];

    public static function key(string $name): string
    {
        return self::CACHE_KEY.$name;
    }

    public static function del($id): bool
    {
        Cache::forget(self::key('topics:'.$id));

        return Cache::forget(self::key('group:'.$id));
    }

    public static function membership(Group $group): string
    {
        if ($group->is_private) {
            return 'private';
        }

        return $group->local_only ? 'local' : 'public';
    }

    public static function plain(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function categories(): array
    {
        return Cache::remember(self::key('categories'), 86400, function () {
            return GroupCategory::whereActive(true)
                ->orderBy('order')
                ->get(['id', 'name', 'slug'])
                ->map(fn ($category) => [
                    'id' => (string) $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                ])
                ->values()
                ->all();
        });
    }

    public static function category($id): ?array
    {
        return collect(self::categories())->firstWhere('id', (string) $id);
    }

    public static function group($id, ?int $pid = null, ?GroupMember $member = null, bool $withMember = false): ?array
    {
        $res = Cache::remember(self::key('group:'.$id), 86400, function () use ($id) {
            $group = Group::whereNull('status')->find($id);

            if (! $group) {
                return null;
            }

            $metadata = is_array($group->metadata) ? $group->metadata : [];

            return [
                'id' => (string) $group->id,
                'name' => $group->name,
                'handle' => $group->slug,
                'activitypub' => (bool) $group->activitypub,
                'description' => self::plain($group->description),
                'url' => $group->url(),
                'avatar' => $metadata['avatar']['copy'] ?? $metadata['avatar']['url'] ?? null,
                'header' => $metadata['header']['copy'] ?? $metadata['header']['url'] ?? null,
                'category_id' => (string) $group->category_id,
                'membership' => self::membership($group),
                'member_count' => ! $group->local && is_numeric($metadata['member_count'] ?? null)
                    ? (int) $metadata['member_count']
                    : $group->members()->whereJoinRequest(false)->count(),
                'remote' => GroupRemoteService::details($group),
                'remote_acct' => $group->local ? null : $group->acct,
                'discoverable' => (bool) $group->discoverable,
                'sensitive' => (bool) $group->is_nsfw,
                'signed_in_only' => self::signedInOnly($group),
                'members_hidden' => self::membersHidden($group),
                'media_layout' => self::mediaLayout($group),
                'remote_posting' => GroupFederationService::remotePosting($group),
                'open_interactions' => self::opensInteractions($group),
                'pinned_layout' => GroupModerationService::pinnedLayout($group),
                'founder_id' => $group->profile_id ? (string) $group->profile_id : null,
                'created_at' => $group->created_at?->toAtomString(),
                'last_active_at' => $group->last_active_at?->toAtomString(),
            ];
        });

        if (! $res) {
            return null;
        }

        $res['category'] = self::category($res['category_id']);
        $res['founder'] = $res['founder_id'] ? AccountService::get($res['founder_id'], true) : null;
        $remote = $res['remote'] ?? null;
        $res['remote'] = $remote;
        $res['federated'] = $remote !== null || (($res['activitypub'] ?? false)
            && ($res['handle'] ?? null)
            && $res['membership'] !== 'local'
            && GroupFederationService::local());
        $res['acct'] = $remote !== null
            ? ($res['remote_acct'] ?? null)
            : ($res['federated'] ? $res['handle'].'@'.config('pixelfed.domain.app') : null);
        unset($res['category_id'], $res['founder_id'], $res['activitypub'], $res['remote_acct']);

        if ($pid) {
            if (! $withMember) {
                $member = GroupMember::whereGroupId($id)->whereProfileId($pid)->first();
            }
            $res['self'] = self::self((int) $id, $pid, $member, (bool) ($res['open_interactions'] ?? false));

            if ($remote !== null && ($remote['posting_restricted'] ?? false)) {
                $res['self']['can_post'] = false;
            }

        } else {
            $res['self'] = null;
        }

        return $res;
    }

    public static function opensInteractions(Group $group): bool
    {
        if ($group->is_private || $group->status !== null) {
            return false;
        }

        if (GroupRemoteService::isRemote($group)) {
            return true;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return (bool) ($metadata['open_interactions'] ?? false);
    }

    public static function signedInOnly(Group $group): bool
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return ! $group->is_private && (bool) ($metadata['signed_in_only'] ?? false);
    }

    public static function mediaLayout(Group $group): string
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $layout = $metadata['media_layout'] ?? null;

        return is_string($layout) && in_array($layout, self::MEDIA_LAYOUTS, true) ? $layout : self::MEDIA_LAYOUTS[0];
    }

    public static function membersHidden(Group $group): bool
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];

        return (bool) ($metadata['hide_members'] ?? false);
    }

    public static function groups(iterable $ids, ?int $pid): array
    {
        $ids = collect($ids)->map(fn ($id) => (string) $id)->values();

        $members = $pid && $ids->isNotEmpty()
            ? GroupMember::whereProfileId($pid)->whereIn('group_id', $ids->all())->get()->keyBy('group_id')
            : collect();

        return $ids
            ->map(fn ($id) => self::group($id, $pid, $members->get($id), true))
            ->filter()
            ->values()
            ->all();
    }

    public static function self(int $gid, int $pid, ?GroupMember $member, bool $open = false): array
    {
        $joined = $member && ! $member->join_request;
        $role = $joined ? $member->role : null;
        $limits = $joined || $open ? GroupService::getInteractionLimits($gid, $pid)['limits'] : null;
        $interacts = $joined || $open;

        return [
            'is_member' => $joined,
            'role' => $role,
            'requested' => (bool) ($member && $member->join_request && ! $member->rejected_at),
            'rejected' => (bool) ($member && $member->join_request && $member->rejected_at),
            'can_post' => $joined && (bool) ($limits['can_post'] ?? true),
            'can_comment' => $interacts && (bool) ($limits['can_comment'] ?? true),
            'can_like' => $interacts && (bool) ($limits['can_like'] ?? true),
            'can_moderate' => in_array($role, self::MODERATOR_ROLES, true),
            'can_manage' => in_array($role, self::ADMIN_ROLES, true),
            'notify_level' => $joined ? (in_array($member->notify_level, GroupNotificationPreferences::LEVELS, true) ? $member->notify_level : 'default') : null,
        ];
    }

    public static function posts(iterable $models, ?int $pid, bool $withGroup = false): array
    {
        $models = collect($models)->values();
        $ids = $models->pluck('id')->all();

        $liked = $pid && $ids
            ? GroupLike::whereProfileId($pid)->whereIn('status_id', $ids)->pluck('status_id')->map(fn ($id) => (string) $id)->all()
            : [];

        $comments = self::latestComments($ids);

        $filtered = $pid ? UserFilterService::filters($pid) : [];
        $counts = self::topLevelCounts($ids, $filtered);
        $tops = self::topComments($ids, $filtered);
        $topLiked = $pid && $tops->isNotEmpty()
            ? GroupLike::whereProfileId($pid)->whereIn('comment_id', $tops->pluck('id')->all())->pluck('comment_id')->map(fn ($id) => (string) $id)->all()
            : [];

        $groups = $withGroup
            ? collect(self::groups($models->pluck('group_id')->unique(), null))->keyBy('id')
            : collect();

        $roles = self::commentRoles($comments->values()->merge($tops->values()));
        $stories = $pid ? GroupStoryShareService::flags($models) : [];
        $polls = GroupPollService::forPosts($ids, $pid);

        return $models
            ->map(function ($gp) use ($liked, $comments, $tops, $topLiked, $counts, $groups, $pid, $withGroup, $roles, $stories, $polls) {
                $post = self::post($gp->group_id, $gp->id, $pid, in_array((string) $gp->id, $liked, true), $gp->rendered);

                if (! $post) {
                    return null;
                }

                $comment = $comments->get($gp->id);
                $post['latest_comment'] = $comment ? self::comment($comment, false, $roles[$comment->group_id.':'.$comment->profile_id] ?? null) : null;

                $top = $tops->get($gp->id);
                $post['top_comment'] = $top
                    ? self::comment($top, in_array((string) $top->id, $topLiked, true), $roles[$top->group_id.':'.$top->profile_id] ?? null)
                    : null;
                $post['top_level_count'] = (int) ($counts[$gp->id] ?? 0);
                $post['story_shareable'] = (bool) ($stories[(int) $gp->id] ?? false);
                $post['poll'] = $polls[(int) $gp->id] ?? null;

                if ($withGroup) {
                    $group = $groups->get((string) $gp->group_id);
                    $post['group'] = $group ? self::groupSummary($group) : null;
                }

                return $post;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return Collection<int|string, GroupComment>
     */
    public static function latestComments(array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }

        $times = GroupComment::query()->whereIn('status_id', $ids)
            ->whereNull('in_reply_to_id')
            ->selectRaw('status_id, max(created_at) as latest_at')
            ->groupBy('status_id')
            ->pluck('latest_at', 'status_id');

        if ($times->isEmpty()) {
            return collect();
        }

        return GroupComment::query()->whereIn('status_id', $times->keys()->all())
            ->whereNull('in_reply_to_id')
            ->where(function ($q) use ($times) {
                foreach ($times as $status => $at) {
                    $q->orWhere(fn ($pair) => $pair->where('status_id', $status)->where('created_at', $at));
                }
            })
            ->orderByDesc('id')
            ->get()
            ->unique('status_id')
            ->keyBy('status_id');
    }

    /**
     * @param  array<int, mixed>  $ids
     * @param  array<int, mixed>  $filtered
     * @return array<int|string, int>
     */
    public static function topLevelCounts(array $ids, array $filtered = []): array
    {
        if (! $ids) {
            return [];
        }

        return GroupComment::query()->whereIn('status_id', $ids)
            ->whereNull('in_reply_to_id')
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered))
            ->selectRaw('status_id, count(*) as aggregate')
            ->groupBy('status_id')
            ->pluck('aggregate', 'status_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * @param  array<int, mixed>  $ids
     * @param  array<int, mixed>  $filtered
     * @return Collection<int|string, GroupComment>
     */
    public static function topComments(array $ids, array $filtered = []): Collection
    {
        if (! $ids) {
            return collect();
        }

        $roots = fn () => GroupComment::query()->whereIn('status_id', $ids)
            ->whereNull('in_reply_to_id')
            ->when($filtered, fn ($q) => $q->whereNotIn('profile_id', $filtered));

        $most = $roots()
            ->selectRaw('status_id, max(likes_count) as top_likes')
            ->groupBy('status_id')
            ->pluck('top_likes', 'status_id');

        if ($most->isEmpty()) {
            return collect();
        }

        return $roots()
            ->where(function ($q) use ($most) {
                foreach ($most as $status => $likes) {
                    $q->orWhere(fn ($pair) => $pair->where('status_id', $status)->where('likes_count', (int) $likes));
                }
            })
            ->orderBy('id')
            ->get()
            ->unique('status_id')
            ->keyBy('status_id');
    }

    public static function post($gid, $id, ?int $pid, ?bool $liked = null, ?string $rendered = null): ?array
    {
        $status = GroupPostService::get($gid, $id);

        if (! $status || ! in_array($status['pf_type'] ?? null, self::POST_TYPES, true)) {
            return null;
        }

        $account = AccountService::get($status['account']['id'] ?? null, true);

        if (! $account) {
            return null;
        }

        if ($liked === null) {
            $liked = $pid ? GroupLike::whereProfileId($pid)->whereStatusId($id)->exists() : false;
        }

        $remote = is_string($status['remote_url'] ?? null) ? $status['remote_url'] : null;
        $origin = is_string($status['origin_url'] ?? null) && str_starts_with($status['origin_url'], 'https://') ? $status['origin_url'] : $remote;
        $link = is_array($status['link'] ?? null) && is_string($status['link']['url'] ?? null) ? $status['link'] : null;

        return [
            'id' => (string) $status['id'],
            'group_id' => (string) $gid,
            'url' => $status['url'],
            'type' => $status['pf_type'],
            'title' => is_string($status['title'] ?? null) && $status['title'] !== '' ? $status['title'] : null,
            'content_text' => self::plain($status['content_text'] ?? null) ?? '',
            'content_html' => is_string($rendered) && $rendered !== '' ? $rendered : null,
            'emojis' => CustomEmoji::scan(trim(($status['title'] ?? '')."\n".($status['content_text'] ?? '')."\n".($status['spoiler_text'] ?? '')), false, CustomEmoji::domainFor($account['id'] ?? null)),
            'created_at' => $status['created_at'],
            'edited_at' => $status['edited_at'] ?? null,
            'sensitive' => (bool) ($status['sensitive'] ?? false),
            'spoiler_text' => $status['spoiler_text'] ?? '',
            'language' => is_string($status['language'] ?? null) ? $status['language'] : null,
            'media_attachments' => GroupCameraService::apply(
                is_array($status['media_attachments'] ?? null) ? $status['media_attachments'] : [],
                $status['id'],
                $account['id'] ?? null,
                $remote === null,
                $pid
            ),
            'favourites_count' => (int) ($status['favourites_count'] ?? 0),
            'favourited' => $liked,
            'reply_count' => (int) ($status['reply_count'] ?? 0),
            'comments_disabled' => (bool) ($status['comments_disabled'] ?? false),
            'pinned' => ! empty($status['pinned_at']),
            'remote' => $remote !== null,
            'origin' => $remote !== null ? [
                'domain' => (string) parse_url($remote, PHP_URL_HOST),
                'url' => $origin !== null && str_starts_with($origin, 'https://') ? $origin : null,
            ] : null,
            'link' => $link ? [
                'url' => $link['url'],
                'domain' => preg_replace('/^www\./', '', (string) parse_url($link['url'], PHP_URL_HOST)),
                'image' => is_string($link['copy'] ?? null) ? $link['copy'] : (is_string($link['image'] ?? null) ? $link['image'] : null),
            ] : null,
            'account' => $account,
        ];
    }

    public static function comments(iterable $models, ?int $pid): array
    {
        $models = collect($models)->values();
        $ids = $models->pluck('id')->all();

        $liked = $pid && $ids
            ? GroupLike::whereProfileId($pid)->whereIn('comment_id', $ids)->pluck('comment_id')->map(fn ($id) => (string) $id)->all()
            : [];

        $roles = self::commentRoles($models);

        return $models
            ->map(fn ($comment) => self::comment(
                $comment,
                in_array((string) $comment->id, $liked, true),
                $roles[$comment->group_id.':'.$comment->profile_id] ?? null
            ))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  iterable<int, GroupComment>  $comments
     * @return array<string, string>
     */
    public static function commentRoles(iterable $comments): array
    {
        $comments = collect($comments);

        if ($comments->isEmpty()) {
            return [];
        }

        return DB::table('group_members')
            ->whereIn('group_id', $comments->pluck('group_id')->unique()->values()->all())
            ->whereIn('profile_id', $comments->pluck('profile_id')->unique()->values()->all())
            ->whereIn('role', self::MODERATOR_ROLES)
            ->where('join_request', false)
            ->get(['group_id', 'profile_id', 'role'])
            ->mapWithKeys(fn ($row) => [$row->group_id.':'.$row->profile_id => (string) $row->role])
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function comment(GroupComment $comment, bool $liked, ?string $role = null): ?array
    {
        $account = AccountService::get($comment->profile_id, true);

        if (! $account) {
            return null;
        }

        return [
            'id' => (string) $comment->id,
            'post_id' => (string) $comment->status_id,
            'in_reply_to_id' => $comment->in_reply_to_id ? (string) $comment->in_reply_to_id : null,
            'content_text' => self::plain($comment->caption) ?? '',
            'content_html' => is_string($comment->rendered) && $comment->rendered !== '' ? $comment->rendered : null,
            'emojis' => CustomEmoji::scan(trim((string) $comment->caption."\n".(string) $comment->cw_summary), false, CustomEmoji::domainFor($comment->profile_id)),
            'created_at' => $comment->created_at?->toAtomString(),
            'edited_at' => $comment->edited_at?->toAtomString(),
            'favourites_count' => (int) $comment->likes_count,
            'favourited' => $liked,
            'reply_count' => (int) $comment->replies_count,
            'sensitive' => (bool) $comment->is_nsfw,
            'spoiler_text' => $comment->cw_summary ? (self::plain($comment->cw_summary) ?? '') : '',
            'language' => $comment->language,
            'media_attachments' => $comment->type === 'photo' ? GroupMediaService::comment((int) $comment->id) : [],
            'role' => $role,
            'remote' => is_string($comment->remote_url) && $comment->remote_url !== '',
            'origin' => self::commentOrigin($comment),
            'account' => $account,
        ];
    }

    /**
     * @return array{domain: string, url: string|null}|null
     */
    public static function commentOrigin(GroupComment $comment): ?array
    {
        $remote = is_string($comment->remote_url) && $comment->remote_url !== '' ? $comment->remote_url : null;

        if ($remote === null) {
            return null;
        }

        $metadata = is_string($comment->metadata) ? json_decode($comment->metadata, true) : $comment->metadata;
        $page = is_array($metadata) && is_string($metadata['url'] ?? null) ? $metadata['url'] : null;
        $url = collect([$page, $remote])->first(fn ($value) => is_string($value) && str_starts_with($value, 'https://'));

        return [
            'domain' => (string) parse_url($remote, PHP_URL_HOST),
            'url' => $url,
        ];
    }

    public static function groupSummary(array $group): array
    {
        return [
            'id' => $group['id'],
            'name' => $group['name'],
            'url' => $group['url'],
            'avatar' => $group['avatar'],
            'membership' => $group['membership'],
            'media_layout' => $group['media_layout'] ?? self::MEDIA_LAYOUTS[0],
        ];
    }

    public static function topics($gid): array
    {
        return Cache::remember(self::key('topics:'.$gid), 600, function () use ($gid) {
            $counts = GroupPostHashtag::whereGroupId($gid)
                ->groupBy('hashtag_id')
                ->orderByDesc('total')
                ->limit(20)
                ->get(['hashtag_id', DB::raw('count(*) as total')]);

            $names = GroupHashtag::whereIn('id', $counts->pluck('hashtag_id')->all())
                ->whereBanned(false)
                ->pluck('name', 'id');

            return $counts
                ->filter(fn ($row) => $names->has($row->hashtag_id))
                ->map(fn ($row) => [
                    'name' => $names->get($row->hashtag_id),
                    'count' => (int) $row->getAttribute('total'),
                ])
                ->values()
                ->all();
        });
    }

    public static function memberPreview($gid, int $pid): array
    {
        $followed = GroupMember::whereGroupId($gid)
            ->whereJoinRequest(false)
            ->where('group_members.profile_id', '!=', $pid)
            ->join('followers', 'followers.following_id', '=', 'group_members.profile_id')
            ->where('followers.profile_id', $pid);

        $followedCount = (clone $followed)->count();
        $ids = (clone $followed)
            ->orderByDesc('group_members.id')
            ->limit(5)
            ->pluck('group_members.profile_id')
            ->map(fn ($id) => (int) $id);

        if ($ids->count() < 5) {
            $ids = $ids->merge(
                GroupMember::whereGroupId($gid)
                    ->whereJoinRequest(false)
                    ->whereNotIn('profile_id', $ids->merge([$pid])->all())
                    ->orderByDesc('id')
                    ->limit(5 - $ids->count())
                    ->pluck('profile_id')
            );
        }

        return [
            'accounts' => $ids
                ->map(fn ($id) => AccountService::get($id, true))
                ->filter()
                ->values()
                ->all(),
            'followed_count' => $followedCount,
        ];
    }

    public static function forgetPost($gid, $id): void
    {
        GroupPostService::del($gid, $id);
    }

    public static function touch(Group $group): void
    {
        $group->last_active_at = now();
        $group->saveQuietly();
        self::del($group->id);
    }
}
