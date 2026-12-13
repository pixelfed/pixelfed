<?php

namespace App\Services\Admin;

use App\Models\AccountInterstitial;
use App\Models\Collection as ProfileCollection;
use App\Models\DmMessage;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\Profile;
use App\Models\Report;
use App\Models\StarterKit;
use App\Models\Status;
use App\Models\Story;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AccountSuspensionService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupFederationService;
use App\Services\Groups\GroupMediaService;
use App\Services\Groups\GroupPostService;
use App\Services\StatusService;
use App\Services\StoryService;
use App\Util\Database\DatabaseDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class AccountContentService
{
    public const TYPES = ['all', 'posts', 'comments', 'shares', 'groups', 'stories', 'collections', 'kits'];

    public const FILTERS = ['media', 'reported', 'sensitive'];

    public const SINCE = ['day' => 1, 'week' => 7, 'month' => 30];

    public const ACTIONS = ['remove', 'cw', 'uncw'];

    public const PER_PAGE = 40;

    public const BULK_MAX = 100;

    public const HIDDEN_SCOPES = ['direct', 'draft'];

    public const STORY_STATUS_TYPES = ['story', 'story:reply', 'story:reaction', 'story:live'];

    public const VIDEO_TYPES = ['video', 'video:album', 'photo:video:album'];

    /**
     * Short keys used in item keys and the paging cursor.
     */
    public const SOURCES = [
        's' => 'statuses',
        'gp' => 'group_posts',
        'gc' => 'group_comments',
        'st' => 'stories',
        'co' => 'collections',
        'kt' => 'kits',
    ];

    private const TYPE_SOURCES = [
        'all' => ['s', 'gp', 'gc', 'st', 'co', 'kt'],
        'posts' => ['s'],
        'comments' => ['s'],
        'shares' => ['s'],
        'groups' => ['gp', 'gc'],
        'stories' => ['st'],
        'collections' => ['co'],
        'kits' => ['kt'],
    ];

    private const COUNTS_KEY = 'pf:admin:account-content:counts:v2:';

    /**
     * @param  list<string>  $filters
     * @return array{data: list<array<string, mixed>>, next_cursor: ?string}
     */
    public static function page(Profile $profile, User $actor, string $type, array $filters, string $q, ?string $since, ?string $cursor): array
    {
        $positions = self::decodeCursor($cursor);
        $limit = self::PER_PAGE + 1;
        $queues = [];

        foreach (self::TYPE_SOURCES[$type] as $source) {
            if (($positions[$source] ?? null) === 'done') {
                continue;
            }

            $query = self::source($source, $profile, $type, $filters, $q, $since);

            if (! $query) {
                $positions[$source] = 'done';

                continue;
            }

            $key = $query->getModel()->getQualifiedKeyName();

            if (isset($positions[$source])) {
                $query->where($key, '<', $positions[$source]);
            }

            $queues[$source] = $query->orderByDesc($key)->limit($limit)->get()->values()->all();
        }

        $used = array_fill_keys(array_keys($queues), 0);
        $taken = [];

        while (count($taken) < self::PER_PAGE) {
            $pick = null;

            foreach ($queues as $source => $rows) {
                $head = $rows[$used[$source]] ?? null;

                if ($head && (! $pick || self::time($head) > self::time($pick[1]))) {
                    $pick = [$source, $head];
                }
            }

            if (! $pick) {
                break;
            }

            $taken[] = $pick;
            $used[$pick[0]]++;
        }

        $more = false;

        foreach ($queues as $source => $rows) {
            $count = $used[$source];

            if ($count > 0) {
                $positions[$source] = (string) $rows[$count - 1]->getKey();
            }

            if ($count === count($rows) && count($rows) < $limit) {
                $positions[$source] = 'done';
            } else {
                $more = true;
            }
        }

        return [
            'data' => self::present($taken, $profile, $actor),
            'next_cursor' => $more ? self::encodeCursor($positions) : null,
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function counts(Profile $profile): array
    {
        return Cache::remember(self::COUNTS_KEY.$profile->id, 120, function () use ($profile) {
            $pid = (int) $profile->id;
            $statuses = self::statuses($pid, 'all')
                ->selectRaw('count(case when reblog_of_id is null and in_reply_to_id is null then 1 end) as posts')
                ->selectRaw('count(case when reblog_of_id is null and in_reply_to_id is not null then 1 end) as comments')
                ->selectRaw('count(case when reblog_of_id is not null then 1 end) as shares')
                ->toBase()
                ->first();

            $counts = [
                'posts' => (int) ($statuses->posts ?? 0),
                'comments' => (int) ($statuses->comments ?? 0),
                'shares' => (int) ($statuses->shares ?? 0),
                'groups' => GroupPost::query()->where('profile_id', $pid)->count() + GroupComment::query()->where('profile_id', $pid)->count(),
                'stories' => Story::query()->where('profile_id', $pid)->count(),
                'collections' => ProfileCollection::query()->where('profile_id', $pid)->count(),
                'kits' => StarterKit::query()->where('profile_id', $pid)->count(),
            ];

            return ['all' => array_sum($counts)] + $counts + [
                'messages' => DmMessage::query()->where('profile_id', $pid)->count(),
            ];
        });
    }

    public static function forgetCounts(Profile $profile): void
    {
        Cache::forget(self::COUNTS_KEY.$profile->id);
    }

    /**
     * @return array<string, mixed>
     */
    public static function header(Profile $profile, ?User $user): array
    {
        $account = AdminPresenter::account((int) $profile->id) ?? [];

        return [
            'id' => (string) $profile->id,
            'user_id' => $user ? (string) $user->id : null,
            'acct' => $account['acct'] ?? ltrim((string) $profile->username, '@'),
            'display_name' => $account['display_name'] ?? (string) ($profile->name ?? ''),
            'emojis' => $account['emojis'] ?? [],
            'avatar' => $account['avatar'] ?? null,
            'local' => $profile->domain === null,
            'domain' => $profile->domain,
            'created_at' => $profile->created_at?->toJSON(),
            'suspended' => $user ? $user->status === AccountSuspensionService::STATUS : false,
            'open_reports' => Report::query()->whereNull('admin_seen')->where('reported_profile_id', $profile->id)->count(),
            'protected' => self::isProtected($profile),
        ];
    }

    public static function isProtected(Profile $profile): bool
    {
        return $profile->domain === null && (bool) $profile->user?->is_admin;
    }

    /**
     * @param  list<string>  $keys
     * @return array{done: int, skipped: int}
     */
    public static function bulk(Profile $profile, User $actor, string $action, array $keys): array
    {
        $ids = [];

        foreach (array_unique($keys) as $key) {
            [$source, $id] = explode(':', $key, 2);
            $ids[$source][] = (int) $id;
        }

        $protected = self::isProtected($profile);
        $pid = (int) $profile->id;
        $actorPid = (int) $actor->profile_id;
        $done = 0;

        if (! $protected && ! empty($ids['s']) && StaffService::can($actor, 'posts')) {
            $statuses = self::statuses($pid, 'all')->whereIn('id', $ids['s'])->get();

            foreach ($statuses as $status) {
                if ($action !== 'remove' && $status->reblog_of_id) {
                    continue;
                }

                if ($action === 'remove') {
                    ModerationService::deleteStatus($status);
                    Report::query()
                        ->whereIn('object_type', ModerationService::STATUS_TYPES)
                        ->where('object_id', $status->id)
                        ->whereNull('admin_seen')
                        ->update(['admin_seen' => now()]);
                    AuditService::log($actor, 'post.delete', 'status', (int) $status->id, [
                        'account' => ltrim((string) $profile->username, '@'),
                        'local' => (bool) $status->local,
                        'from' => 'account_content',
                    ]);
                } else {
                    ModerationService::markSensitive($status, $action === 'cw', $actor);
                    AuditService::log($actor, $action === 'cw' ? 'post.cw' : 'post.uncw', 'status', (int) $status->id, ['from' => 'account_content']);
                }

                $done++;
            }
        }

        $canGroups = ! $protected && StaffService::can($actor, 'groups');
        $posts = $canGroups && ! empty($ids['gp']) ? GroupPost::query()->where('profile_id', $pid)->whereIn('id', $ids['gp'])->get() : collect();
        $comments = $canGroups && $action === 'remove' && ! empty($ids['gc'])
            ? GroupComment::query()->where('profile_id', $pid)->whereIn('id', $ids['gc'])->get()
            : collect();
        $groups = Group::query()
            ->whereIn('id', $posts->pluck('group_id')->merge($comments->pluck('group_id'))->unique()->all())
            ->get()
            ->keyBy('id');

        foreach ($posts as $post) {
            $group = $groups->get($post->group_id);

            if (! $group) {
                continue;
            }

            if ($action === 'remove') {
                GroupContentService::deletePost($group, $post, $actorPid, null, false);
                GroupFederationService::postDeleted($group, $post, $actorPid);
                AuditService::log($actor, 'group_post.remove', 'group_post', (int) $post->id, ['group' => (int) $group->id]);
            } else {
                $post->is_nsfw = $action === 'cw';
                $post->saveQuietly();
                GroupPostService::del($group->id, $post->id);
                AuditService::log($actor, $action === 'cw' ? 'group_post.cw' : 'group_post.uncw', 'group_post', (int) $post->id, ['group' => (int) $group->id]);
            }

            $done++;
        }

        foreach ($comments as $comment) {
            $group = $groups->get($comment->group_id);

            if (! $group) {
                continue;
            }

            GroupContentService::deleteComment($group, $comment, $actorPid, null, false);
            GroupFederationService::commentDeleted($group, $comment, $actorPid);
            AuditService::log($actor, 'group_comment.remove', 'group_comment', (int) $comment->id, ['group' => (int) $group->id]);
            $done++;
        }

        if (! $protected && $action === 'remove' && ! empty($ids['st']) && StaffService::can($actor, 'stories')) {
            foreach (Story::query()->where('profile_id', $pid)->whereIn('id', $ids['st'])->get() as $story) {
                if (StoryService::removeByStaff($story)) {
                    AuditService::log($actor, 'story.remove', 'story', (int) $story->id, [
                        'account' => ltrim((string) $profile->username, '@'),
                        'local' => (bool) $story->local,
                        'from' => 'account_content',
                    ]);
                }

                $done++;
            }
        }

        self::forgetCounts($profile);

        return ['done' => $done, 'skipped' => max(0, count(array_unique($keys)) - $done)];
    }

    /**
     * @param  list<string>  $filters
     */
    protected static function source(string $source, Profile $profile, string $type, array $filters, string $q, ?string $since): ?Builder
    {
        $media = in_array('media', $filters, true);
        $reported = in_array('reported', $filters, true);
        $sensitive = in_array('sensitive', $filters, true);
        $like = $q === '' ? null : '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $pid = (int) $profile->id;

        $query = match ($source) {
            's' => self::statuses($pid, $type),
            'gp' => GroupPost::query()->where('profile_id', $pid),
            'gc' => GroupComment::query()->where('profile_id', $pid),
            'st' => $like !== null || $sensitive ? null : Story::query()->where('profile_id', $pid),
            'co' => $media || $reported ? null : ProfileCollection::query()->where('profile_id', $pid),
            'kt' => $media || $reported ? null : StarterKit::query()->where('profile_id', $pid),
            default => null,
        };

        if (! $query) {
            return null;
        }

        $table = $query->getModel()->getTable();

        if (isset(self::SINCE[$since])) {
            $query->where($table.'.created_at', '>=', now()->subDays(self::SINCE[$since]));
        }

        if ($media) {
            match ($source) {
                's' => $query->whereExists(fn ($w) => $w->selectRaw('1')->from('media')->whereColumn('media.status_id', 'statuses.id')),
                'gp', 'gc' => $query->whereExists(fn ($w) => $w->selectRaw('1')
                    ->from('group_media')
                    ->whereColumn('group_media.status_id', $table.'.id')
                    ->where('group_media.is_comment', $source === 'gc')),
                default => null,
            };
        }

        if ($sensitive) {
            match ($source) {
                's', 'gp', 'gc', 'co' => $query->where($table.'.is_nsfw', true),
                'kt' => $query->where(fn ($w) => $w->where('sensitive', true)->orWhere('staff_sensitive', true)),
                default => null,
            };
        }

        if ($reported) {
            match ($source) {
                's' => $query->whereIn('statuses.id', self::openReports(ModerationService::STATUS_TYPES, $pid)),
                'st' => $query->whereIn('stories.id', self::openReports(ModerationService::STORY_TYPES, $pid)),
                'gp' => $query->whereIn('group_posts.id', GroupReport::query()->select('item_id')->where('item_type', GroupPost::class)->where('open', true)),
                'gc' => $query->whereIn('group_comments.id', GroupReport::query()->select('item_id')->where('item_type', GroupComment::class)->where('open', true)),
                default => null,
            };
        }

        if ($like !== null) {
            $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';

            match ($source) {
                's', 'gp', 'gc' => $query->whereRaw("{$table}.caption {$operator} ? ESCAPE '!'", [$like]),
                'co' => $query->where(fn ($w) => $w->whereRaw("title {$operator} ? ESCAPE '!'", [$like])
                    ->orWhereRaw("description {$operator} ? ESCAPE '!'", [$like])),
                'kt' => $query->where(fn ($w) => $w->whereRaw("name {$operator} ? ESCAPE '!'", [$like])
                    ->orWhereRaw("description {$operator} ? ESCAPE '!'", [$like])),
                default => null,
            };
        }

        return $query;
    }

    /**
     * @return Builder<Status>
     */
    protected static function statuses(int $pid, string $type): Builder
    {
        $query = Status::query()
            ->where('profile_id', $pid)
            ->whereNotIn('scope', self::HIDDEN_SCOPES)
            ->where(fn ($w) => $w->whereNull('type')->orWhereNotIn('type', self::STORY_STATUS_TYPES));

        match ($type) {
            'posts' => $query->whereNull('reblog_of_id')->whereNull('in_reply_to_id'),
            'comments' => $query->whereNull('reblog_of_id')->whereNotNull('in_reply_to_id'),
            'shares' => $query->whereNotNull('reblog_of_id'),
            default => null,
        };

        return $query;
    }

    /**
     * @param  list<string>  $types
     * @return Builder<Report>
     */
    protected static function openReports(array $types, int $pid): Builder
    {
        return Report::query()
            ->select('object_id')
            ->whereIn('object_type', $types)
            ->where('reported_profile_id', $pid)
            ->whereNull('admin_seen');
    }

    protected static function time(Model $row): int
    {
        return (int) ($row->getAttribute('created_at')?->getTimestamp() ?? 0);
    }

    /**
     * @param  list<array{0: string, 1: Model}>  $taken
     * @return list<array<string, mixed>>
     */
    protected static function present(array $taken, Profile $profile, User $actor): array
    {
        if (! $taken) {
            return [];
        }

        $ids = [];

        foreach ($taken as [$source, $row]) {
            $ids[$source][] = (int) $row->getKey();
        }

        $protected = self::isProtected($profile);
        $can = [
            'posts' => ! $protected && StaffService::can($actor, 'posts'),
            'groups' => ! $protected && StaffService::can($actor, 'groups'),
            'stories' => ! $protected && StaffService::can($actor, 'stories'),
        ];

        $statusReports = self::reportCounts(ModerationService::STATUS_TYPES, $ids['s'] ?? []);
        $storyReports = self::reportCounts(ModerationService::STORY_TYPES, $ids['st'] ?? []);
        $held = empty($ids['s']) ? [] : AccountInterstitial::query()
            ->where('type', 'post.autospam')
            ->whereIn('item_type', ModerationService::STATUS_TYPES)
            ->whereIn('item_id', $ids['s'])
            ->whereNull('appeal_handled_at')
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $groupReports = self::groupReportCounts($ids['gp'] ?? [], $ids['gc'] ?? []);
        $groupIds = [];

        foreach ($taken as [$source, $row]) {
            if ($source === 'gp' || $source === 'gc') {
                $groupIds[] = (int) $row->getAttribute('group_id');
            }
        }

        $groups = $groupIds ? Group::query()->whereIn('id', array_unique($groupIds))->pluck('name', 'id')->all() : [];

        return array_map(function (array $pick) use ($can, $statusReports, $storyReports, $held, $groupReports, $groups) {
            [$source, $row] = $pick;

            return match ($source) {
                's' => self::presentStatus($row, $can['posts'], (int) ($statusReports[$row->getKey()] ?? 0), in_array((int) $row->getKey(), $held, true)),
                'gp' => self::presentGroupPost($row, $can['groups'], (int) ($groupReports['gp'][$row->getKey()] ?? 0), $groups),
                'gc' => self::presentGroupComment($row, $can['groups'], (int) ($groupReports['gc'][$row->getKey()] ?? 0), $groups),
                'st' => self::presentStory($row, $can['stories'], (int) ($storyReports[$row->getKey()] ?? 0)),
                'co' => self::presentCollection($row),
                default => self::presentKit($row),
            };
        }, $taken);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function presentStatus(Status $status, bool $canAct, int $reports, bool $held): array
    {
        $kind = $status->reblog_of_id ? 'share' : ($status->in_reply_to_id ? 'comment' : 'post');
        $source = StatusService::get($kind === 'share' ? $status->reblog_of_id : $status->id, false);
        $media = $source['media_attachments'] ?? [];
        $first = $media[0] ?? null;
        $text = AdminPresenter::text($kind === 'share' ? null : ($status->caption ?? ($source['content_text'] ?? null)), 200);
        $context = null;

        if ($kind === 'share') {
            $acct = $source['account']['acct'] ?? null;
            $text = $acct ? 'Shared a post by @'.$acct : 'Shared a post';
        } elseif ($kind === 'comment') {
            $acct = $status->in_reply_to_profile_id ? (AccountService::get((int) $status->in_reply_to_profile_id, true)['acct'] ?? null) : null;
            $context = $acct ? 'On a post by @'.$acct : 'A reply';
        } elseif (count($media) > 1) {
            $context = 'Album, '.count($media).' items';
        }

        $actions = [];

        if ($canAct) {
            $actions = $kind === 'share' ? ['remove'] : ['remove', $status->is_nsfw ? 'uncw' : 'cw'];
        }

        return [
            'key' => 's:'.$status->id,
            'kind' => $kind,
            'id' => (string) $status->id,
            'text' => $text,
            'spoiler_text' => $kind === 'share' ? null : ($status->cw_summary ?: null),
            'context' => $context,
            'preview' => $first['preview_url'] ?? ($first['url'] ?? null),
            'blurhash' => $first['blurhash'] ?? null,
            'media_count' => count($media),
            'video' => in_array($source['pf_type'] ?? $status->type, self::VIDEO_TYPES, true),
            'where' => $kind === 'comment' ? 'Replies' : 'Profile',
            'visibility' => self::visibility((string) $status->scope),
            'likes' => $kind === 'share' ? null : (int) $status->likes_count,
            'comments' => $kind === 'share' ? null : (int) $status->reply_count,
            'created_at' => $status->created_at?->toJSON(),
            'expires_at' => null,
            'sensitive' => (bool) $status->is_nsfw,
            'reports' => $reports,
            'held' => $held,
            'removing' => false,
            'actions' => $actions,
            'admin_post_id' => (string) ($kind === 'share' ? $status->reblog_of_id : $status->id),
            'url' => $source['url'] ?? $status->url(),
            'media' => [],
        ];
    }

    /**
     * @param  array<int, string>  $groups
     * @return array<string, mixed>
     */
    protected static function presentGroupPost(GroupPost $post, bool $canAct, int $reports, array $groups): array
    {
        $media = GroupMediaService::get($post->id);
        $first = $media[0] ?? null;
        $group = $groups[$post->group_id] ?? 'A group';

        return [
            'key' => 'gp:'.$post->id,
            'kind' => 'group_post',
            'id' => (string) $post->id,
            'text' => AdminPresenter::text($post->title ?: $post->caption, 200),
            'spoiler_text' => $post->cw_summary ?: null,
            'context' => 'In '.$group,
            'preview' => self::groupPreview($first),
            'blurhash' => $first['blurhash'] ?? null,
            'media_count' => count($media),
            'video' => ($first['type'] ?? null) === 'video',
            'where' => $group,
            'visibility' => 'group',
            'likes' => (int) $post->likes_count,
            'comments' => (int) ($post->reply_count ?? 0),
            'created_at' => $post->created_at?->toJSON(),
            'expires_at' => null,
            'sensitive' => (bool) $post->is_nsfw,
            'reports' => $reports,
            'held' => false,
            'removing' => false,
            'actions' => $canAct ? ['remove', $post->is_nsfw ? 'uncw' : 'cw'] : [],
            'admin_post_id' => null,
            'url' => url($post->url()),
            'media' => [],
        ];
    }

    /**
     * @param  array<int, string>  $groups
     * @return array<string, mixed>
     */
    protected static function presentGroupComment(GroupComment $comment, bool $canAct, int $reports, array $groups): array
    {
        $media = GroupMediaService::comment((int) $comment->id);
        $first = $media[0] ?? null;
        $group = $groups[$comment->group_id] ?? 'A group';

        return [
            'key' => 'gc:'.$comment->id,
            'kind' => 'group_comment',
            'id' => (string) $comment->id,
            'text' => AdminPresenter::text($comment->caption, 200),
            'spoiler_text' => $comment->cw_summary ?: null,
            'context' => 'On a post in '.$group,
            'preview' => self::groupPreview($first),
            'blurhash' => $first['blurhash'] ?? null,
            'media_count' => count($media),
            'video' => ($first['type'] ?? null) === 'video',
            'where' => $group,
            'visibility' => 'group',
            'likes' => (int) $comment->likes_count,
            'comments' => (int) $comment->replies_count,
            'created_at' => $comment->created_at?->toJSON(),
            'expires_at' => null,
            'sensitive' => (bool) $comment->is_nsfw,
            'reports' => $reports,
            'held' => false,
            'removing' => false,
            'actions' => $canAct ? ['remove'] : [],
            'admin_post_id' => null,
            'url' => $comment->status_id ? url('/groups/'.$comment->group_id.'/p/'.$comment->status_id) : null,
            'media' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function presentStory(Story $story, bool $canAct, int $reports): array
    {
        $video = $story->type === 'video';
        $src = $story->path ? url(Storage::url($story->path)) : $story->media_url;
        $removing = ! $story->active && Cache::has(StoryService::REMOVAL_KEY.$story->id);
        $seconds = $video && $story->duration ? ', '.(int) $story->duration.' seconds' : '';

        return [
            'key' => 'st:'.$story->id,
            'kind' => 'story',
            'id' => (string) $story->id,
            'text' => ($video ? 'Story, video' : 'Story, photo').$seconds,
            'spoiler_text' => null,
            'context' => (int) $story->view_count === 1 ? '1 view' : number_format((int) $story->view_count).' views',
            'preview' => $video ? null : $src,
            'blurhash' => null,
            'media_count' => 1,
            'video' => $video,
            'where' => 'Stories',
            'visibility' => $story->public ? 'public' : 'followers',
            'likes' => null,
            'comments' => null,
            'created_at' => $story->created_at?->toJSON(),
            'expires_at' => $story->expires_at?->toJSON(),
            'sensitive' => false,
            'reports' => $reports,
            'held' => false,
            'removing' => $removing,
            'actions' => $canAct && ! $removing ? ['remove'] : [],
            'admin_post_id' => null,
            'url' => null,
            'media' => $src ? [[
                'id' => (string) $story->id,
                'type' => $video ? 'video' : 'image',
                'url' => $src,
                'preview_url' => $video ? null : $src,
                'description' => null,
            ]] : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function presentCollection(ProfileCollection $collection): array
    {
        $items = (int) ($collection->total_items ?? $collection->items()->count());

        return [
            'key' => 'co:'.$collection->id,
            'kind' => 'collection',
            'id' => (string) $collection->id,
            'text' => AdminPresenter::text($collection->title, 200) ?? 'Untitled collection',
            'spoiler_text' => null,
            'context' => $items === 1 ? '1 item' : number_format($items).' items',
            'preview' => null,
            'blurhash' => null,
            'media_count' => 0,
            'video' => false,
            'where' => 'Collections',
            'visibility' => $collection->published_at ? self::visibility((string) $collection->visibility) : 'draft',
            'likes' => null,
            'comments' => null,
            'created_at' => $collection->created_at?->toJSON(),
            'expires_at' => null,
            'sensitive' => (bool) $collection->is_nsfw,
            'reports' => 0,
            'held' => false,
            'removing' => false,
            'actions' => [],
            'admin_post_id' => null,
            'url' => $collection->published_at ? $collection->url() : null,
            'media' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function presentKit(StarterKit $kit): array
    {
        return [
            'key' => 'kt:'.$kit->id,
            'kind' => 'kit',
            'id' => (string) $kit->id,
            'text' => AdminPresenter::text($kit->name, 200) ?? 'Untitled starter kit',
            'spoiler_text' => null,
            'context' => (int) $kit->follows_count === 1 ? '1 follow' : number_format((int) $kit->follows_count).' follows',
            'preview' => null,
            'blurhash' => null,
            'media_count' => 0,
            'video' => false,
            'where' => 'Starter kits',
            'visibility' => $kit->hidden_at ? 'hidden' : ($kit->discoverable ? 'public' : 'unlisted'),
            'likes' => null,
            'comments' => null,
            'created_at' => $kit->created_at?->toJSON(),
            'expires_at' => null,
            'sensitive' => (bool) ($kit->sensitive || $kit->staff_sensitive),
            'reports' => 0,
            'held' => false,
            'removing' => false,
            'actions' => [],
            'admin_post_id' => null,
            'url' => $kit->url(),
            'media' => [],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $media
     */
    protected static function groupPreview(?array $media): ?string
    {
        if (! $media || ($media['type'] ?? null) === 'video') {
            return null;
        }

        return $media['preview_url'] ?? ($media['url'] ?? null);
    }

    protected static function visibility(string $scope): string
    {
        return match ($scope) {
            'private' => 'followers',
            'unlisted', 'archived', 'draft' => $scope,
            default => 'public',
        };
    }

    /**
     * @param  list<string>  $types
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    protected static function reportCounts(array $types, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return Report::query()
            ->whereIn('object_type', $types)
            ->whereIn('object_id', $ids)
            ->whereNull('admin_seen')
            ->selectRaw('object_id, count(*) as total')
            ->groupBy('object_id')
            ->pluck('total', 'object_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * @param  list<int>  $posts
     * @param  list<int>  $comments
     * @return array{gp: array<int, int>, gc: array<int, int>}
     */
    protected static function groupReportCounts(array $posts, array $comments): array
    {
        $out = ['gp' => [], 'gc' => []];

        foreach (['gp' => [GroupPost::class, $posts], 'gc' => [GroupComment::class, $comments]] as $key => [$class, $ids]) {
            if (! $ids) {
                continue;
            }

            $out[$key] = GroupReport::query()
                ->where('item_type', $class)
                ->whereIn('item_id', array_map('strval', $ids))
                ->where('open', true)
                ->selectRaw('item_id, count(*) as total')
                ->groupBy('item_id')
                ->pluck('total', 'item_id')
                ->mapWithKeys(fn ($total, $id) => [(int) $id => (int) $total])
                ->all();
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $positions
     */
    protected static function encodeCursor(array $positions): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($positions)), '+/', '-_'), '=');
    }

    /**
     * @return array<string, string>
     */
    protected static function decodeCursor(?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            return [];
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        abort_unless(is_array($data), 422, 'This list changed. Reload the page.');

        $out = [];

        foreach ($data as $source => $value) {
            if (isset(self::SOURCES[$source]) && is_string($value) && ($value === 'done' || preg_match('/^\d{1,20}$/', $value))) {
                $out[$source] = $value;
            }
        }

        return $out;
    }
}
